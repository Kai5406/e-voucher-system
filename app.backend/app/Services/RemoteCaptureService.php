<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\RemoteCapturePairing;
use App\Models\RemoteCaptureRequest;
use App\Models\RemoteCaptureStation;
use App\Models\User;
use App\Models\VerificationTicket;
use App\Rules\NationalId;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * "Send to PC": a handset hands one beneficiary's fingerprint step to a PC.
 *
 * The rules that keep it honest:
 *
 *  - A station only answers handsets that typed its current pairing code. The
 *    code is six digits and lives ten minutes, so a code read over somebody's
 *    shoulder later is worthless.
 *  - The PC officer must confirm the face against the photo the handset sent
 *    before the fingers go back. That is audited with their name.
 *  - The templates exist on the server only between "taken" and "collected",
 *    encrypted, and are deleted on collection or expiry. The handset then
 *    pushes them with the beneficiary like any other capture.
 *  - A request lives fifteen minutes. A person does not stand at a desk longer.
 */
class RemoteCaptureService
{
    public const PAIR_CODE_MINUTES = 10;

    public const REQUEST_MINUTES = 15;

    /** A photo is ~40-80 KB as JPEG; base64 adds a third. Generous ceiling. */
    public const MAX_PHOTO_CHARS = 400_000;

    /** Open (or reopen) this user's station and give it a fresh pairing code. */
    public function openStation(User $user, ?string $label = null): RemoteCaptureStation
    {
        $station = RemoteCaptureStation::query()
            ->where('user_id', $user->getKey())
            ->whereNull('closed_at')
            ->latest()
            ->first();

        $station ??= new RemoteCaptureStation(['user_id' => $user->getKey()]);

        $station->forceFill([
            'label' => $label ?: ($station->label ?? $user->name.'\'s PC'),
            'pair_code' => $this->freshCode(),
            'pair_code_expires_at' => now()->addMinutes(self::PAIR_CODE_MINUTES),
            'last_seen_at' => now(),
        ])->save();

        Auditor::log('remote_capture.station_opened', $station, ['label' => $station->label], $user);

        return $station;
    }

    public function closeStation(RemoteCaptureStation $station, User $user): void
    {
        $station->forceFill(['closed_at' => now(), 'pair_code' => null])->save();

        $station->requests()
            ->where('status', RemoteCaptureRequest::PENDING)
            ->get()
            ->each(fn (RemoteCaptureRequest $r) => $this->retire($r, RemoteCaptureRequest::CANCELLED));

        Auditor::log('remote_capture.station_closed', $station, [], $user);
    }

    /** A handset user types the code shown on the PC. */
    public function pair(User $user, string $code): RemoteCaptureStation
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';

        $station = RemoteCaptureStation::query()
            ->whereNull('closed_at')
            ->where('pair_code', $code)
            ->where('pair_code_expires_at', '>', now())
            ->first();

        if ($station === null) {
            throw ValidationException::withMessages([
                'code' => 'This code is not valid or has expired. Ask the PC officer for the code currently on screen.',
            ]);
        }

        RemoteCapturePairing::query()->updateOrCreate(
            ['station_id' => $station->getKey(), 'user_id' => $user->getKey()],
            ['revoked_at' => null],
        );

        Auditor::log('remote_capture.paired', $station, ['handset_user' => $user->name], $user);

        return $station;
    }

    public function isPaired(RemoteCaptureStation $station, User $user): bool
    {
        return $station->isOpen() && RemoteCapturePairing::query()
            ->where('station_id', $station->getKey())
            ->where('user_id', $user->getKey())
            ->whereNull('revoked_at')
            ->exists();
    }

    /**
     * @param  array{client_reference: string, full_name: string, national_id: string, photo?: ?string, fingers: list<string>}  $data
     */
    public function request(RemoteCaptureStation $station, User $user, array $data): RemoteCaptureRequest
    {
        if (! $this->isPaired($station, $user)) {
            throw ValidationException::withMessages([
                'station_id' => 'This phone is not paired with that PC, or the PC has closed. Pair again with the code on the PC screen.',
            ]);
        }

        // A retry of the same request, or the officer pressing Send twice.
        $open = RemoteCaptureRequest::query()
            ->where('station_id', $station->getKey())
            ->where('client_reference', $data['client_reference'])
            ->whereIn('status', [RemoteCaptureRequest::PENDING, RemoteCaptureRequest::COMPLETED])
            ->where('expires_at', '>', now())
            ->first();

        if ($open !== null) {
            return $open;
        }

        $request = RemoteCaptureRequest::query()->create([
            'station_id' => $station->getKey(),
            'requested_by_id' => $user->getKey(),
            'client_reference' => $data['client_reference'],
            'full_name' => $data['full_name'],
            'national_id' => $data['national_id'],
            'photo' => $data['photo'] ?? null,
            'fingers' => array_values($data['fingers']),
            'status' => RemoteCaptureRequest::PENDING,
            'expires_at' => now()->addMinutes(self::REQUEST_MINUTES),
        ]);

        Auditor::log('remote_capture.requested', $station, [
            'request_id' => $request->getKey(),
            'national_id' => $request->national_id,
            'fingers' => $request->fingers,
        ], $user);

        return $request;
    }

    /**
     * What the PC should show now. Expired requests are retired on the way.
     *
     * @return Collection<int, RemoteCaptureRequest>
     */
    public function waiting(RemoteCaptureStation $station, string $kind = RemoteCaptureRequest::CAPTURE): Collection
    {
        $station->forceFill(['last_seen_at' => now()])->save();
        $this->retireExpired($station);

        // Each desk sees its own kind only: the field desk takes fingers, the
        // dealer desk checks them, and neither must answer the other's.
        return $station->requests()
            ->where('kind', $kind)
            ->where('status', RemoteCaptureRequest::PENDING)
            ->with('requestedBy:id,name')
            ->oldest()
            ->get();
    }

    /**
     * A dealer's phone, whose own scanner has failed, asks the paired PC to
     * check the person collecting against their own enrolment.
     *
     * @param  array{client_reference: string, farmer_id: string, voucher_code?: ?string}  $data
     */
    public function requestVerify(RemoteCaptureStation $station, User $user, array $data): RemoteCaptureRequest
    {
        if (! $this->isPaired($station, $user)) {
            throw ValidationException::withMessages([
                'station_id' => 'This phone is not paired with that PC, or the PC has closed. Pair again with the code on the PC screen.',
            ]);
        }

        /** @var Farmer|null $farmer */
        $farmer = Farmer::query()->find($data['farmer_id']);
        if ($farmer === null) {
            throw ValidationException::withMessages([
                'farmer_id' => 'That beneficiary is not in this office.',
            ]);
        }

        $open = RemoteCaptureRequest::query()
            ->where('station_id', $station->getKey())
            ->where('kind', RemoteCaptureRequest::VERIFY)
            ->where('client_reference', $data['client_reference'])
            ->whereIn('status', [RemoteCaptureRequest::PENDING, RemoteCaptureRequest::COMPLETED])
            ->where('expires_at', '>', now())
            ->first();

        if ($open !== null) {
            return $open;
        }

        $request = RemoteCaptureRequest::query()->create([
            'station_id' => $station->getKey(),
            'kind' => RemoteCaptureRequest::VERIFY,
            'farmer_id' => $farmer->getKey(),
            'voucher_code' => $data['voucher_code'] ?? null,
            'requested_by_id' => $user->getKey(),
            'client_reference' => $data['client_reference'],
            'full_name' => $farmer->full_name,
            'national_id' => (string) ($farmer->national_id ?? ''),
            'fingers' => [],
            'status' => RemoteCaptureRequest::PENDING,
            'expires_at' => now()->addMinutes(self::REQUEST_MINUTES),
        ]);

        Auditor::log('remote_verify.requested', $station, [
            'request_id' => $request->getKey(),
            'farmer_id' => $farmer->getKey(),
            'voucher_code' => $request->voucher_code,
        ], $user);

        return $request;
    }

    /**
     * The PC matched the finger. Its check earned a ticket issued to the PC
     * user; the ticket now passes to the phone user who asked, so their
     * hand-over can quote it.
     *
     * That hand-over is the one exception to "a ticket is spent by the
     * account it was issued to", and it is narrow: only along a pairing the
     * phone user made by typing the PC's code, only for the very person the
     * phone asked about, only a live unspent ticket the PC user earned
     * themselves, and audited with both names.
     */
    public function completeVerify(RemoteCaptureRequest $request, User $user, string $ticketId, int $score, string $finger): RemoteCaptureRequest
    {
        if ($request->kind !== RemoteCaptureRequest::VERIFY
            || ! $request->isOpen()
            || $request->status !== RemoteCaptureRequest::PENDING) {
            throw ValidationException::withMessages([
                'request' => 'This request is no longer open. It was cancelled, has expired, or was already answered.',
            ]);
        }

        if (! $this->isPaired($request->station, $request->requestedBy)) {
            throw ValidationException::withMessages([
                'request' => 'The phone that asked is no longer paired with this PC.',
            ]);
        }

        /** @var VerificationTicket|null $ticket */
        $ticket = VerificationTicket::query()->find($ticketId);

        $problem = match (true) {
            $ticket === null => 'That fingerprint check is not known to the server.',
            $ticket->farmer_id !== $request->farmer_id => 'That fingerprint check was for a different person.',
            $ticket->issued_to_id !== $user->getKey() => 'That fingerprint check was not done on this PC.',
            $ticket->isSpent() => 'That fingerprint check has already been used.',
            $ticket->hasExpired() => 'That fingerprint check has expired. Read the finger again.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['verification_ticket_id' => $problem]);
        }

        $ticket->forceFill(['issued_to_id' => $request->requested_by_id])->save();

        $request->forceFill([
            'status' => RemoteCaptureRequest::COMPLETED,
            'completed_by_id' => $user->getKey(),
            'completed_at' => now(),
            'verification_ticket_id' => $ticket->getKey(),
            'verification_score' => $score,
            'verification_finger' => $finger,
        ])->save();

        Auditor::log('remote_verify.completed', $request->station, [
            'request_id' => $request->getKey(),
            'farmer_id' => $request->farmer_id,
            'ticket_id' => $ticket->getKey(),
            'score' => $score,
            'finger' => $finger,
            'checked_by' => $user->name,
            'ticket_passed_to' => $request->requestedBy?->name,
        ], $user);

        return $request;
    }

    /**
     * The PC took the fingers. The face check is compulsory: the PC officer
     * never saw this person at the handset, and the photo is the only link.
     *
     * @param  list<array{finger: string, template: string, template_format: string, quality: ?int, device_model: ?string, device_serial: ?string}>  $captures
     */
    public function complete(RemoteCaptureRequest $request, User $user, array $captures, bool $faceConfirmed): RemoteCaptureRequest
    {
        if ($request->kind !== RemoteCaptureRequest::CAPTURE
            || ! $request->isOpen()
            || $request->status !== RemoteCaptureRequest::PENDING) {
            throw ValidationException::withMessages([
                'request' => 'This request is no longer open. It was cancelled, has expired, or was already answered.',
            ]);
        }

        if (! $faceConfirmed) {
            throw ValidationException::withMessages([
                'face_confirmed' => 'Confirm that the person at the PC is the person in the photograph before sending the fingerprints.',
            ]);
        }

        // A fingers-only recapture takes no new photo on the phone, so the
        // phone sends none. The person is already on file, with a photo:
        // that is the one the PC officer compared (2026-11-19).
        $identityCheck = 'PHOTO';
        if (blank($request->photo)) {
            if ($this->photoOnFile($request, $user) === null) {
                throw ValidationException::withMessages([
                    'face_confirmed' => 'No photograph came with this request, and there is none on file for this National ID, so the identity cannot be confirmed here. Cancel it and use the fingerprint desk.',
                ]);
            }
            $identityCheck = 'PHOTO_ON_FILE';
        }

        $max = (int) config('biometrics.max_template_bytes', 8192);
        foreach ($captures as $capture) {
            $bytes = base64_decode((string) $capture['template'], true);
            if ($bytes === false || $bytes === '' || strlen($bytes) > $max) {
                throw ValidationException::withMessages([
                    'captures' => 'One of the fingerprint templates is not valid. Take that finger again.',
                ]);
            }
        }

        $request->forceFill([
            'templates' => array_map(fn (array $c) => [
                'finger' => $c['finger'],
                'template' => $c['template'],
                'template_format' => $c['template_format'],
                'quality' => $c['quality'] ?? null,
                'device_model' => $c['device_model'] ?? null,
                'device_serial' => $c['device_serial'] ?? null,
                'captured_at' => now()->toIso8601String(),
            ], $captures),
            'status' => RemoteCaptureRequest::COMPLETED,
            'completed_by_id' => $user->getKey(),
            'completed_at' => now(),
            // The photo has done its job.
            'photo' => null,
        ])->save();

        Auditor::log('remote_capture.completed', $request->station, [
            'request_id' => $request->getKey(),
            'national_id' => $request->national_id,
            'fingers' => array_column($captures, 'finger'),
            'identity_check' => $identityCheck,
        ], $user);

        return $request;
    }

    /**
     * The photo on file for the person a request names, base64, for the PC
     * officer to compare when the phone sent none. Null when there is no
     * such person, no photo, or the officer may not see photographs.
     */
    public function photoOnFile(RemoteCaptureRequest $request, User $viewer): ?string
    {
        if (! $viewer->can('farmers.view_photo')) {
            return null;
        }

        $farmer = Farmer::query()
            ->where('national_id', NationalId::normalise((string) $request->national_id))
            ->whereNotNull('photo_path')
            ->first();

        $bytes = $farmer === null ? null : app(FarmerPhotoService::class)->read($farmer);

        return $bytes === null ? null : base64_encode($bytes);
    }

    /**
     * The handset asks how its request stands. A completed request hands its
     * templates over exactly once and then forgets them.
     *
     * @return array{status: string, captures: list<array<string, mixed>>, verification?: array<string, mixed>}
     */
    public function collect(RemoteCaptureRequest $request, User $user): array
    {
        if ($request->status === RemoteCaptureRequest::PENDING && $request->expires_at->isPast()) {
            $this->retire($request, RemoteCaptureRequest::EXPIRED);
        }

        if ($request->status !== RemoteCaptureRequest::COMPLETED) {
            return ['status' => $request->status, 'captures' => []];
        }

        // A check hands over its ticket, once. The ticket itself stays
        // single-use, so collecting twice could not pay out twice anyway.
        if ($request->kind === RemoteCaptureRequest::VERIFY) {
            $request->forceFill([
                'status' => RemoteCaptureRequest::COLLECTED,
                'collected_at' => now(),
            ])->save();

            Auditor::log('remote_verify.collected', $request->station, [
                'request_id' => $request->getKey(),
                'ticket_id' => $request->verification_ticket_id,
            ], $user);

            return [
                'status' => RemoteCaptureRequest::COMPLETED,
                'captures' => [],
                'verification' => [
                    'ticket_id' => $request->verification_ticket_id,
                    'score' => $request->verification_score,
                    'finger' => $request->verification_finger,
                    'checked_by' => $request->completedBy?->name,
                ],
            ];
        }

        $captures = $request->templates ?? [];

        $request->forceFill([
            'templates' => null,
            'status' => RemoteCaptureRequest::COLLECTED,
            'collected_at' => now(),
        ])->save();

        Auditor::log('remote_capture.collected', $request->station, [
            'request_id' => $request->getKey(),
            'fingers' => array_column($captures, 'finger'),
        ], $user);

        return ['status' => RemoteCaptureRequest::COMPLETED, 'captures' => $captures];
    }

    public function cancel(RemoteCaptureRequest $request, User $user): void
    {
        if (in_array($request->status, [RemoteCaptureRequest::PENDING, RemoteCaptureRequest::COMPLETED], true)) {
            $this->retire($request, RemoteCaptureRequest::CANCELLED);
            Auditor::log('remote_capture.cancelled', $request->station, ['request_id' => $request->getKey()], $user);
        }
    }

    private function retireExpired(RemoteCaptureStation $station): void
    {
        $station->requests()
            ->whereIn('status', [RemoteCaptureRequest::PENDING, RemoteCaptureRequest::COMPLETED])
            ->where('expires_at', '<=', now())
            ->get()
            ->each(fn (RemoteCaptureRequest $r) => $this->retire($r, RemoteCaptureRequest::EXPIRED));
    }

    private function retire(RemoteCaptureRequest $request, string $status): void
    {
        $request->forceFill(['status' => $status, 'photo' => null, 'templates' => null])->save();
    }

    private function freshCode(): string
    {
        do {
            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        } while (RemoteCaptureStation::query()
            ->where('pair_code', $code)
            ->where('pair_code_expires_at', '>', now())
            ->exists());

        return $code;
    }
}
