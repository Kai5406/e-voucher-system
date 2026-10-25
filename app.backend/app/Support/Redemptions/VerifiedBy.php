<?php

namespace App\Support\Redemptions;

use App\Enums\VerificationMethod;
use App\Enums\VerificationPolicy;
use App\Models\Farmer;
use App\Models\VerificationTicket;

/**
 * How the person at the counter was proved, settled and ready to be written
 * onto every row of a hand-over.
 *
 * Built by [\App\Services\RedemptionVerificationService] once the claim has
 * survived every check, so the existence of one of these means the check
 * passed. [\App\Services\RedemptionService] then copies it onto each
 * redemption row — one per input — because a row is the unit somebody audits,
 * and a row that cannot say how its collector was verified is not auditable.
 */
final readonly class VerifiedBy
{
    /**
     * @param  VerificationTicket|null  $ticket  the server-issued fetch of the template; null for an
     *                                           offline match or a non-biometric check
     * @param  int|null  $score  the matcher's own score, as the device reported it: diagnostic only,
     *                           never compared to a threshold on the server
     * @param  bool  $offline  a fingerprint match made against a template already on the handset,
     *                         with no server to corroborate it
     * @param  Farmer  $subject  the person actually verified — the group leader, when a leader collects
     */
    public function __construct(
        public VerificationMethod $method,
        public VerificationPolicy $policy,
        public ?VerificationTicket $ticket,
        public ?int $score,
        public ?string $finger,
        public ?string $note,
        public bool $offline,
        public Farmer $subject,
    ) {}

    public function wasOverridden(): bool
    {
        return $this->method === VerificationMethod::OVERRIDE;
    }

    /**
     * The columns to write on a redemption row.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'verification_method' => $this->method->value,
            'verification_policy' => $this->policy->value,
            'verification_ticket_id' => $this->ticket?->getKey(),
            'verification_score' => $this->score,
            'verification_finger' => $this->finger,
            'verification_note' => $this->note,
            'verification_overridden' => $this->wasOverridden(),
            'verification_offline' => $this->offline,
        ];
    }

    /**
     * One line for a slip, a receipt or a log: what was checked, and how well
     * it can be stood behind.
     */
    public function summary(): string
    {
        return match (true) {
            $this->wasOverridden() => 'Handed over on '.($this->note !== null ? 'a written override' : 'an override')
                .' — no fingerprint or ID card',
            $this->method === VerificationMethod::FINGERPRINT && $this->offline => 'Fingerprint matched on the device (offline)',
            $this->method === VerificationMethod::FINGERPRINT => 'Fingerprint matched against the enrolled template',
            default => $this->method->label(),
        };
    }
}
