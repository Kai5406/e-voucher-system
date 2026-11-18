<?php

namespace App\Services;

use App\Enums\RosterMatchMethod;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\FarmerRevision;
use App\Models\RecapturePermit;
use App\Models\RosterEntry;
use App\Models\User;
use App\Rules\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Controlled recapture: redoing parts of a farmer already verified.
 *
 * Mistakes in the field used to be fixed by deleting the farmer on the web.
 * The phone then refused to verify the person again, the PMU line stayed
 * stuck on nobody, and there was no record of what had been wrong.
 *
 * Now:
 *
 *  1. Somebody with `farmers.allow_recapture` grants a permit for named parts
 *     (details, photo, fingerprints) with a reason. It lasts 7 days and
 *     replaces any permit still open for the same farmer.
 *  2. The phone or the desk redoes those parts on the SAME farmer: same code,
 *     same PMU line unless the officer picks another, same vouchers.
 *  3. Every redone part is kept as a FarmerRevision, old beside new. For a
 *     photo or fingers only metadata is kept, never the image or template.
 *  4. The permit closes itself once every part in it is redone.
 */
class RecaptureService
{
    public const VALID_DAYS = 7;

    /** The farmer fields a DETAILS recapture may change. */
    public const DETAIL_FIELDS = [
        'full_name', 'national_id', 'phone', 'phone_belongs_to', 'phone_owner_name',
        'language', 'gender', 'age', 'household_size', 'farm_size_ha', 'disability_status',
        'group_id', 'ta_id', 'gvh_id', 'village_id', 'section_id', 'gps_lat', 'gps_lng',
    ];

    public function __construct(private readonly BiometricService $biometrics) {}

    /**
     * @param  list<string>  $scope
     * @param  bool  $selfGranted  started by the field officer, not the office
     */
    public function grant(Farmer $farmer, array $scope, string $reason, User $actor, bool $selfGranted = false): RecapturePermit
    {
        $scope = array_values(array_intersect(RecapturePermit::PARTS, $scope));
        if ($scope === []) {
            throw ValidationException::withMessages(['scope' => 'Choose at least one part to recapture.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Say what was wrong, for example "photo of the wrong person".']);
        }

        return DB::transaction(function () use ($farmer, $scope, $reason, $actor, $selfGranted): RecapturePermit {
            // One open permit per farmer: a new one replaces the old.
            RecapturePermit::query()->where('farmer_id', $farmer->getKey())->active()->get()
                ->each(fn (RecapturePermit $old) => $this->close($old, 'REPLACED', $actor));

            $permit = RecapturePermit::create([
                'farmer_id' => $farmer->getKey(),
                'scope' => $scope,
                'done' => [],
                'reason' => $reason,
                'granted_by_id' => $actor->getKey(),
                'granted_at' => now(),
                'expires_at' => now()->addDays(self::VALID_DAYS),
                'self_granted' => $selfGranted,
            ]);

            Auditor::log(
                $selfGranted ? 'farmer.recapture.started_in_field' : 'farmer.recapture.allowed',
                $farmer,
                ['scope' => $scope, 'reason' => $reason],
                $actor,
            );

            return $permit;
        });
    }

    public function revoke(RecapturePermit $permit, User $actor): RecapturePermit
    {
        if (! $permit->isActive()) {
            throw ValidationException::withMessages(['permit' => 'This recapture is already closed.']);
        }

        $this->close($permit, 'REVOKED', $actor);
        Auditor::log('farmer.recapture.revoked', $permit->farmer, ['permit_id' => $permit->getKey()], $actor);

        return $permit->refresh();
    }

    public function activeFor(Farmer $farmer): ?RecapturePermit
    {
        return RecapturePermit::query()
            ->where('farmer_id', $farmer->getKey())
            ->active()
            ->with('grantedBy:id,name')
            ->latest('granted_at')
            ->first();
    }

    /**
     * The permit a request names, held to: it belongs to this farmer, it is
     * open, and it covers this part.
     */
    public function permitFor(Farmer $farmer, ?string $permitId, string $part): RecapturePermit
    {
        $permit = $permitId === null ? null : RecapturePermit::query()->find($permitId);

        if ($permit === null || $permit->farmer_id !== $farmer->getKey() || ! $permit->allows($part)) {
            throw ValidationException::withMessages([
                'recapture_permit_id' => 'This recapture is not allowed any more. Ask the office to allow it again.',
            ]);
        }

        return $permit;
    }

    /**
     * Redo the details. Only fields that changed are written and recorded.
     *
     * @param  array<string, mixed>  $data
     */
    public function recaptureDetails(
        Farmer $farmer,
        RecapturePermit $permit,
        array $data,
        User $actor,
        string $source,
        ?string $device = null,
    ): Farmer {
        return DB::transaction(function () use ($farmer, $permit, $data, $actor, $source, $device): Farmer {
            $changes = [];
            foreach (self::DETAIL_FIELDS as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }
                $old = $this->plain($farmer->getAttribute($field));
                $new = $this->plain($data[$field]);
                if ($old != $new) {
                    $changes[$field] = [$old, $new];
                    $farmer->setAttribute($field, $data[$field]);
                }
            }
            if (isset($changes['phone'])) {
                $farmer->phone_well_formed = PhoneNumber::matches($farmer->phone);
            }

            // A different PMU line: the old one is released, the new bound.
            $newLine = $data['roster_entry_id'] ?? null;
            $current = $farmer->rosterEntry;
            if ($newLine !== null && $newLine !== $current?->getKey()) {
                $line = RosterEntry::query()->findOrFail($newLine);
                if ($line->farmer_id !== null) {
                    throw ValidationException::withMessages(['roster_entry_id' => 'That PMU line is already verified for somebody else.']);
                }
                if ($current !== null) {
                    app(RosterMatchService::class)->unbind($current, $actor, 'Recapture: matched to another line.');
                }
                $farmer->save();
                app(RosterMatchService::class)->bind($line, $farmer, RosterMatchMethod::MANUAL, $actor, 'Recapture: '.$permit->reason);
                $changes['pmu_line'] = [$current?->label(), $line->label()];
            }

            $farmer->save();
            $this->record($farmer, $permit, RecapturePermit::DETAILS, $changes, $actor, $source, $device);

            return $farmer->refresh();
        });
    }

    /**
     * Keep a change made by editing the record on the console, the same way
     * a recapture is kept: old beside new, with who did it. No permit; it
     * shows as "Edited on the web".
     *
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     */
    public function recordWebEdit(Farmer $farmer, array $changes, ?User $actor): void
    {
        if ($changes === []) {
            return;
        }

        FarmerRevision::create([
            'farmer_id' => $farmer->getKey(),
            'part' => RecapturePermit::DETAILS,
            'source' => 'WEB',
            'actor_id' => $actor?->getKey(),
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }

    /**
     * Before the first finger of a FINGERPRINTS recapture is saved, the old
     * set goes, all of it: the point is a fresh set from the right person.
     * Kept as metadata in the revision.
     */
    public function clearFingersOnce(Farmer $farmer, RecapturePermit $permit, User $actor, string $source, ?string $device = null): void
    {
        $done = $permit->done ?? [];
        if (isset($done['FINGERPRINTS_CLEARED'])) {
            return;
        }

        $old = $farmer->fingerprints()->get()->map(fn (FarmerFingerprint $p) => [
            'finger' => $p->finger->value,
            'quality' => $p->quality,
            'captured_at' => $p->captured_at?->toIso8601String(),
            'captured_via' => $p->captured_via,
            'template_sha256' => hash('sha256', (string) $p->template),
        ])->all();

        $farmer->fingerprints()->delete();

        $done['FINGERPRINTS_CLEARED'] = now()->toIso8601String();
        $permit->forceFill(['done' => $done])->save();

        FarmerRevision::create([
            'farmer_id' => $farmer->getKey(),
            'recapture_permit_id' => $permit->getKey(),
            'part' => RecapturePermit::FINGERPRINTS,
            'source' => $source,
            'actor_id' => $actor->getKey(),
            'device' => $device,
            'changes' => ['removed' => $old],
            'created_at' => now(),
        ]);
    }

    /** After a recaptured finger is saved: done once enough are on file. */
    public function fingerSaved(Farmer $farmer, RecapturePermit $permit): void
    {
        if ($this->biometrics->isEnrolled($farmer)) {
            $this->markDone($farmer, $permit, RecapturePermit::FINGERPRINTS);
        }
    }

    /**
     * @param  array<string, mixed>  $before  the old photo's metadata
     */
    public function photoReplaced(Farmer $farmer, RecapturePermit $permit, array $before, User $actor, string $source, ?string $device = null): void
    {
        $this->record($farmer, $permit, RecapturePermit::PHOTO, [
            'old' => $before,
            'new' => [
                'bytes' => $farmer->photo_bytes,
                'sha256' => $farmer->photo_sha256,
                'captured_at' => $farmer->photo_captured_at?->toIso8601String(),
            ],
        ], $actor, $source, $device);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(Farmer $farmer, RecapturePermit $permit, string $part, array $changes, User $actor, string $source, ?string $device): void
    {
        FarmerRevision::create([
            'farmer_id' => $farmer->getKey(),
            'recapture_permit_id' => $permit->getKey(),
            'part' => $part,
            'source' => $source,
            'actor_id' => $actor->getKey(),
            'device' => $device,
            'changes' => $changes,
            'created_at' => now(),
        ]);

        Auditor::log('farmer.recaptured', $farmer, ['part' => $part, 'fields' => array_keys($changes)], $actor);

        $this->markDone($farmer, $permit, $part);
    }

    private function markDone(Farmer $farmer, RecapturePermit $permit, string $part): void
    {
        $done = $permit->done ?? [];
        $first = array_intersect(array_keys($done), RecapturePermit::PARTS) === [];
        $done[$part] ??= now()->toIso8601String();
        $permit->forceFill(['done' => $done])->save();

        // Counted once per permit, on the first part redone.
        if ($first) {
            $farmer->forceFill([
                'recaptured_at' => now(),
                'recapture_count' => $farmer->recapture_count + 1,
            ])->save();
        }

        if (array_diff($permit->scope, array_keys($done)) === []) {
            $this->close($permit, 'COMPLETED', null);
        }
    }

    private function close(RecapturePermit $permit, string $why, ?User $actor): void
    {
        $permit->forceFill([
            'closed_at' => now(),
            'closed_by_id' => $actor?->getKey(),
            'close_reason' => $why,
        ])->save();
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}
