<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\User;
use App\Rules\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FarmerService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $registeredBy = null): Farmer
    {
        $reference = $data['client_reference'] ?? null;

        try {
            return DB::transaction(function () use ($data, $registeredBy): Farmer {
                $farmer = new Farmer;
                $farmer->fill($data);
                $farmer->farmer_code = $this->generateUniqueFarmerCode();
                $farmer->validation_status = $data['validation_status'] ?? 'PENDING';
                $farmer->disability_status = $data['disability_status'] ?? 'NONE';
                $farmer->phone_well_formed = PhoneNumber::matches($farmer->phone);
                if ($registeredBy !== null) {
                    $farmer->registered_by_id = $registeredBy->getKey();
                }
                $farmer->save();

                Auditor::log('farmer.registered', $farmer, ['group_id' => $farmer->group_id], $registeredBy);

                return $farmer;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two retries of the same offline capture raced past the replay
            // check in StoreFarmerRequest and both tried to insert. The unique
            // index on client_reference is the tie-break: one won, so hand back
            // the row it created rather than failing a client that is doing
            // exactly what we told it to do. Any other unique violation is a
            // real conflict and still surfaces.
            $existing = $reference === null
                ? null
                : Farmer::query()->where('client_reference', $reference)->first();

            if ($existing === null) {
                throw $e;
            }

            return $existing;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Farmer $farmer, array $data): Farmer
    {
        return DB::transaction(function () use ($farmer, $data): Farmer {
            Auditor::track($farmer);
            $before = $farmer->only(RecaptureService::DETAIL_FIELDS);
            $farmer->fill($data);
            // Derived, never sent by a client: an edit that fixes a number has
            // to clear the flag that put it on the worklist, and an edit that
            // breaks one has to set it.
            $farmer->phone_well_formed = PhoneNumber::matches($farmer->phone);
            $farmer->save();

            $changes = [];
            foreach ($before as $field => $old) {
                $old = $old instanceof \BackedEnum ? $old->value : $old;
                $new = $farmer->getAttribute($field);
                $new = $new instanceof \BackedEnum ? $new->value : $new;
                if ($old != $new) {
                    $changes[$field] = [$old, $new];
                }
            }
            app(RecaptureService::class)->recordWebEdit($farmer, $changes, auth()->user());

            Auditor::logChange('farmer.updated', $farmer);

            return $farmer;
        });
    }

    public function delete(Farmer $farmer): void
    {
        Auditor::log('farmer.deleted', $farmer, [
            'farmer_code' => $farmer->farmer_code,
            'national_id' => $farmer->national_id,
        ]);
        $this->releaseLine($farmer);
        $farmer->delete();
    }

    /**
     * Transition a farmer's validation status (community validation workflow).
     * When moving to anything other than PENDING we record who decided.
     */
    public function changeValidation(Farmer $farmer, string $status, ?string $note, ?User $validator = null): Farmer
    {
        $previous = $farmer->validation_status;
        $farmer->validation_status = $status;
        $farmer->validation_note = $note;
        $farmer->validated_by_id = $status === 'PENDING' ? null : $validator?->getKey();
        $farmer->save();

        Auditor::log(
            'farmer.validation_changed',
            $farmer,
            ['from' => $previous, 'to' => $status, 'note' => $note],
            $validator,
        );

        return $farmer;
    }

    /**
     * Bulk-set a validation status across many farmers in one transaction.
     * Logs one audit event per farmer so the trail stays intact.
     *
     * @param  array<int, string>  $farmerIds
     * @return int count of farmers updated
     */
    public function bulkValidate(array $farmerIds, string $status, ?string $note, ?User $validator = null): int
    {
        return DB::transaction(function () use ($farmerIds, $status, $note, $validator): int {
            $count = 0;
            $farmers = Farmer::query()->whereIn('id', $farmerIds)->get();
            foreach ($farmers as $farmer) {
                $previous = $farmer->validation_status;
                if ($previous === $status) {
                    continue;
                }
                $farmer->validation_status = $status;
                $farmer->validation_note = $note;
                $farmer->validated_by_id = $status === 'PENDING' ? null : $validator?->getKey();
                $farmer->save();

                Auditor::log(
                    'farmer.validation_changed',
                    $farmer,
                    ['from' => $previous, 'to' => $status, 'note' => $note, 'bulk' => true],
                    $validator,
                );
                $count++;
            }

            return $count;
        });
    }

    /**
     * Bulk-delete farmers. Logs one audit event per farmer.
     *
     * @param  array<int, string>  $farmerIds
     * @return int count of farmers deleted
     */
    public function bulkDelete(array $farmerIds): int
    {
        return DB::transaction(function () use ($farmerIds): int {
            $farmers = Farmer::query()->whereIn('id', $farmerIds)->get();
            foreach ($farmers as $farmer) {
                Auditor::log('farmer.deleted', $farmer, [
                    'farmer_code' => $farmer->farmer_code,
                    'national_id' => $farmer->national_id,
                    'bulk' => true,
                ]);
                $this->releaseLine($farmer);
                $farmer->delete();
            }

            return $farmers->count();
        });
    }

    /**
     * Free the PMU line a farmer is bound to before the farmer goes. The
     * database only nulled the link, which left the line marked verified on
     * nobody: no phone could verify against it again (5 lines on live, found
     * 2026-11-18).
     */
    private function releaseLine(Farmer $farmer): void
    {
        $line = $farmer->rosterEntry;
        if ($line !== null) {
            app(RosterMatchService::class)->unbind($line, null, 'The farmer it was verified as was deleted.');
        }
    }

    /**
     * Readable, collision-checked code. Format: `F-XXXXXX`.
     */
    private function generateUniqueFarmerCode(): string
    {
        do {
            $code = 'F-'.strtoupper(Str::random(6));
        } while (Farmer::where('farmer_code', $code)->exists());

        return $code;
    }
}
