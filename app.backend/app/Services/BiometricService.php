<?php

namespace App\Services;

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enrolling a beneficiary's fingerprints.
 *
 * The one rule running through this class: **a fingerprint problem must never
 * cost somebody their enrolment.** Worn fingertips are ordinary among people
 * who farm by hand, and a weak capture is a fact about a hoe handle, not about
 * whether a person is entitled to fertiliser. So a low-quality template is
 * stored and flagged for a re-take; it is never refused.
 *
 * What *is* refused is a template that cannot be a template — not base64, or
 * far too large to be a minutiae record. Writing those would leave rows that
 * silently fail to match months later, at a counter, with the beneficiary
 * standing there.
 *
 * Business logic lives here and the controller stays thin, as everywhere else
 * in this backend.
 */
class BiometricService
{
    /**
     * Store a capture, replacing whatever was on file for that finger.
     *
     * Replacing rather than accumulating is on purpose: "what is this person's
     * right thumb" must have exactly one answer at a counter. A clerk should
     * never be in the position of a matcher choosing between two stored
     * versions of the same finger.
     *
     * @param  array<string, mixed>  $data
     */
    public function capture(Farmer $farmer, array $data, ?User $capturedBy = null): FarmerFingerprint
    {
        $template = $this->assertUsableTemplate($data['template'] ?? null);
        $finger = $data['finger'] instanceof FingerPosition
            ? $data['finger']
            : FingerPosition::from((string) $data['finger']);
        $format = $data['template_format'] instanceof TemplateFormat
            ? $data['template_format']
            : TemplateFormat::from((string) $data['template_format']);

        $reference = $data['client_reference'] ?? null;

        try {
            return DB::transaction(function () use (
                $farmer, $finger, $format, $template, $data, $capturedBy
            ): FarmerFingerprint {
                $existing = $farmer->fingerprints()->where('finger', $finger->value)->first();

                // A finger already on file is replaced only by somebody
                // allowed to recapture. A retry of the very capture that wrote
                // it (same client_reference) is not a recapture.
                $isRetry = $existing !== null
                    && ($data['client_reference'] ?? null) !== null
                    && $existing->client_reference === $data['client_reference'];

                // `recapture_allowed` is set by the controller, never from input,
                // when the office granted a recapture permit for this farmer.
                if ($existing !== null && ! $isRetry && $capturedBy !== null && empty($data['recapture_allowed'])
                    && ! $capturedBy->can('farmers.recapture_biometrics')) {
                    throw ValidationException::withMessages([
                        'finger' => 'This finger is already on file. Only a system administrator can recapture it.',
                    ]);
                }

                $print = $existing ?? new FarmerFingerprint;
                $print->farmer_id = $farmer->getKey();
                $print->finger = $finger;
                $print->template_format = $format;
                $print->template = $template;
                $print->quality = isset($data['quality']) ? (int) $data['quality'] : null;
                $print->device_model = $data['device_model'] ?? config('biometrics.device_model');
                $print->device_serial = $data['device_serial'] ?? null;
                // A device whose clock runs fast reports a read in the future;
                // the server's clock is the right one, so it caps the time.
                $print->captured_at = isset($data['captured_at'])
                    ? min(Carbon::parse($data['captured_at']), now())
                    : now();
                $print->captured_by_id = $capturedBy?->getKey();
                $print->client_reference = $data['client_reference'] ?? null;
                $print->captured_via = $data['captured_via'] ?? 'HANDSET';
                $print->identity_check = $data['identity_check'] ?? null;
                $print->save();

                // The template is never in the audit payload. The event that
                // a finger was enrolled is what a reviewer needs; the bytes
                // would put beneficiaries' biometrics in the audit table too.
                Auditor::log(
                    $existing === null ? 'farmer.fingerprint.captured' : 'farmer.fingerprint.recaptured',
                    $farmer,
                    [
                        'finger' => $finger->value,
                        'template_format' => $format->value,
                        'quality' => $print->quality,
                        'device_serial' => $print->device_serial,
                        'captured_via' => $print->captured_via,
                        'identity_check' => $print->identity_check,
                    ],
                    $capturedBy,
                );

                return $print;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two retries of the same offline capture raced each other. The
            // unique index on client_reference is the tie-break: hand back the
            // row the winner wrote rather than failing a handset that is doing
            // exactly what it was told to do.
            $existing = $reference === null
                ? null
                : FarmerFingerprint::query()->where('client_reference', $reference)->first();

            if ($existing === null) {
                throw $e;
            }

            return $existing;
        }
    }

    /**
     * Forget one finger.
     *
     * Needed because a capture can be taken from the wrong person, and a wrong
     * template is worse than none: it refuses the real beneficiary at the
     * counter while telling nobody why.
     */
    public function forget(Farmer $farmer, FingerPosition $finger, ?User $actor = null): bool
    {
        $print = $farmer->fingerprints()->where('finger', $finger->value)->first();

        if ($print === null) {
            return false;
        }

        $print->delete();

        Auditor::log('farmer.fingerprint.deleted', $farmer, ['finger' => $finger->value], $actor);

        return true;
    }

    /**
     * What is on file, without the templates.
     *
     * @return Collection<int, FarmerFingerprint>
     */
    public function onFile(Farmer $farmer): Collection
    {
        return $farmer->fingerprints()->with('capturedBy:id,name')->orderBy('finger')->get();
    }

    /**
     * Whether this beneficiary counts as biometrically enrolled.
     *
     * A count of distinct fingers, not of captures. Two separate fingers means
     * a hand injured between enrolment and redemption does not lock somebody
     * out of their own voucher.
     */
    public function isEnrolled(Farmer $farmer): bool
    {
        return $this->fingerCount($farmer) >= $this->requiredFingers();
    }

    public function fingerCount(Farmer $farmer): int
    {
        return $farmer->fingerprints()->distinct()->count('finger');
    }

    public function requiredFingers(): int
    {
        return max(1, (int) config('biometrics.required_fingers', 3));
    }

    /**
     * Where enrolment stands, for the console and the handset.
     *
     * `needs_retake` is the follow-up list: somebody was enrolled, but on a
     * capture weak enough that it may not read again. Finding that out now is
     * cheap; finding it out at a counter is a wasted journey for the
     * beneficiary.
     *
     * @return array<string, mixed>
     */
    public function status(Farmer $farmer): array
    {
        $prints = $this->onFile($farmer);

        return [
            'fingers_on_file' => $prints->count(),
            'fingers_required' => $this->requiredFingers(),
            'enrolled' => $prints->unique('finger')->count() >= $this->requiredFingers(),
            'needs_retake' => $prints->reject(fn (FarmerFingerprint $p): bool => $p->isStrong())
                ->map(fn (FarmerFingerprint $p): string => $p->finger->value)
                ->values()
                ->all(),
            'missing' => collect(FingerPosition::preferredOrder())
                ->reject(fn (FingerPosition $f): bool => $prints->contains('finger', $f))
                ->map(fn (FingerPosition $f): string => $f->value)
                ->values()
                ->all(),
        ];
    }

    /**
     * Refuse what cannot be a template at all.
     *
     * Deliberately only two checks, both about the shape of the bytes rather
     * than the quality of the finger. Anything stricter would start refusing
     * real people.
     *
     * @throws ValidationException
     */
    private function assertUsableTemplate(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw ValidationException::withMessages([
                'template' => 'No fingerprint template was sent.',
            ]);
        }

        $decoded = base64_decode($value, true);

        if ($decoded === false || $decoded === '') {
            throw ValidationException::withMessages([
                'template' => 'That fingerprint template is not valid base64.',
            ]);
        }

        $max = (int) config('biometrics.max_template_bytes', 8192);

        if (strlen($decoded) > $max) {
            // Almost certainly an image, or a bug in the handset. Either way it
            // must not land in the beneficiary table.
            throw ValidationException::withMessages([
                'template' => 'That is too large to be a fingerprint template ('
                    .strlen($decoded).' bytes, limit '.$max.'). A template is a few hundred bytes; '
                    .'an image is not a template.',
            ]);
        }

        return $value;
    }
}
