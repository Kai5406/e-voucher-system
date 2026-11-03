<?php

namespace App\Support\Sms;

use App\Enums\MessageChannel;
use App\Models\OutboxMessage;
use App\Services\Sms\MessageTemplateService;
use App\Support\PermissionsCatalog;

/**
 * The single source of truth for every SMS trigger and the variables its
 * template may use.
 *
 * Triggers are business events wired in code — a template author cannot invent
 * one, because nothing would ever fire it. What this catalog makes safe is the
 * part that *should* be editable: the wording. The builder offers exactly these
 * variables, previews them with the sample values below, and refuses a body
 * that references a placeholder the trigger will never supply. Without that
 * check an editor can silently ship `{farmer_name}` as literal text to a
 * hundred thousand beneficiaries.
 *
 * Edit this file to add a trigger or a variable, then run
 * `php artisan sms:sync-templates` (or the Sync button) to mirror it into the
 * `message_templates` table — the same shape as {@see PermissionsCatalog}.
 *
 * `default_body` is the wording a fresh install starts with and the value
 * "Reset to default" restores; the DB row is what actually gets sent.
 *
 * @phpstan-type VariableSpec array{description: string, sample: string}
 */
class SmsTriggerCatalog
{
    /**
     * @return array<string, array{
     *   label: string,
     *   description: string,
     *   default_body: string,
     *   variables: array<string, VariableSpec>
     * }>
     */
    public function all(): array
    {
        $farmerName = ['description' => "The beneficiary's first name", 'sample' => 'John'];
        $voucherCode = ['description' => 'The voucher code the beneficiary presents at the shop', 'sample' => 'V-7QK4M2'];
        $collectedBy = '"you", or the name and office of the group leader who collected for the farmer';

        return [
            'VOUCHER_ISSUED' => [
                'label' => 'Voucher issued',
                'channels' => [MessageChannel::SMS],
                // A week. For most beneficiaries this message IS the
                // voucher, so it is worth sending a few days late - but not
                // worth sending about a season that has moved on.
                'stale_after_hours' => 168,
                'description' => 'Sent the moment a voucher is allocated to a beneficiary. '
                    .'For most beneficiaries this message IS the voucher — there is no paper and no app — '
                    .'so it must carry both the code and the entitlement.',
                'default_body' => 'Dear {farmer_name}, your SAPP II voucher is {voucher_code}. Entitlement: {entitlement}. '
                    .'Present code {voucher_code} and your national ID at an accredited agro-dealer. '
                    .'Not you? Report to your extension officer.',
                'variables' => [
                    'farmer_name' => $farmerName,
                    'voucher_code' => $voucherCode,
                    'entitlement' => [
                        'description' => 'The package contents, spelled out with quantities',
                        'sample' => 'NPK 50kg, Urea 50kg',
                    ],
                    'package_name' => ['description' => 'The name of the package', 'sample' => 'Starter Pack'],
                    'season' => ['description' => 'The season the voucher belongs to', 'sample' => '2025/26'],
                ],
            ],

            'VOUCHER_REDEEMED' => [
                'label' => 'Voucher redeemed',
                'channels' => [MessageChannel::SMS],
                // Three days. This is the beneficiary's one chance to notice
                // a redemption they did not authorise, and a dispute raised
                // the same week can still be investigated. Weeks later it
                // alarms somebody about something nobody can now check.
                'stale_after_hours' => 72,
                'description' => 'Sent immediately after a redemption. This is the beneficiary\'s only chance to '
                    .'notice a redemption they did not authorise, so it must name the shop — '
                    .'"a transaction occurred" gives them nothing to dispute.',
                'default_body' => 'Dear {farmer_name}, voucher {voucher_code} was redeemed at {dealer_name} on {redeemed_at} '
                    .'({collected}, collected by {collected_by}). '
                    .'If this was NOT you, report it immediately to your extension officer.',
                'variables' => [
                    'farmer_name' => $farmerName,
                    'voucher_code' => $voucherCode,
                    'dealer_name' => ['description' => 'The shop where the voucher was redeemed', 'sample' => 'Kanengo Agro Supplies'],
                    'redeemed_at' => ['description' => 'When the redemption happened', 'sample' => '14/09/2026 10:32'],
                    'collected' => ['description' => 'The inputs handed over on this visit', 'sample' => 'NPK 50kg, Urea 50kg'],
                    'collected_by' => ['description' => $collectedBy, 'sample' => 'Mary Banda (Chairperson)'],
                ],
            ],

            'VOUCHER_PARTIALLY_REDEEMED' => [
                'label' => 'Voucher partly redeemed',
                'channels' => [MessageChannel::SMS],
                // Three days, as above: it carries the same dispute window.
                // It also states what is still owed, and that figure may have
                // changed by the time a stale copy arrives - telling somebody
                // they are owed urea they already collected is worse than
                // telling them nothing.
                'stale_after_hours' => 72,
                'description' => 'Sent after a visit that collected some of the package but not all of it. '
                    .'It must say what is still owed: this message is the only written record the farmer '
                    .'holds of what they can still collect, and it is what they show at the next visit.',
                'default_body' => 'Dear {farmer_name}, {collected} was collected on voucher {voucher_code} at {dealer_name} '
                    .'on {redeemed_at} by {collected_by}. Still to collect: {remaining}. '
                    .'If this was NOT you, report it to your extension officer.',
                'variables' => [
                    'farmer_name' => $farmerName,
                    'voucher_code' => $voucherCode,
                    'dealer_name' => ['description' => 'The shop where the inputs were collected', 'sample' => 'Kanengo Agro Supplies'],
                    'redeemed_at' => ['description' => 'When the visit happened', 'sample' => '14/09/2026 10:32'],
                    'collected' => ['description' => 'The inputs handed over on this visit', 'sample' => 'NPK 50kg'],
                    'remaining' => ['description' => 'The inputs still owed on the voucher', 'sample' => 'Urea 50kg'],
                    'collected_by' => ['description' => $collectedBy, 'sample' => 'you'],
                ],
            ],

            'VOUCHER_CANCELLED' => [
                'label' => 'Voucher cancelled',
                'channels' => [MessageChannel::SMS],
                // A week. The point is to stop somebody walking to a shop, so
                // late is still useful - but a cancellation notice for last
                // season's voucher is only confusing.
                'stale_after_hours' => 168,
                'description' => 'Sent when a voucher is cancelled, so the beneficiary does not travel to a shop '
                    .'with a voucher that will be refused on arrival.',
                'default_body' => 'Dear {farmer_name}, SAPP II voucher {voucher_code} has been cancelled and can no longer '
                    .'be redeemed. Contact your extension officer for details.',
                'variables' => [
                    'farmer_name' => $farmerName,
                    'voucher_code' => $voucherCode,
                ],
            ],

            'VOUCHER_PIN' => [
                'label' => 'Voucher PIN',
                'channels' => [MessageChannel::SMS],
                // A week. The PIN stays valid until replaced, so a late one
                // still works; older than that, the officer has probably
                // replaced it already.
                'stale_after_hours' => 168,
                'description' => 'Sends a member their own secret PIN for their voucher. Two members can share '
                    .'one voucher number; the PIN is theirs alone. Keep the line telling them not to share it.',
                // One segment: 141-150 characters with a real first name, so
                // under 160 for any first name up to 23 letters.
                'default_body' => 'SAPP II: Dear {farmer_name}, your voucher number is {voucher_code} and your PIN is {pin}. '
                    .'Keep the PIN secret. Never share it, not even with the dealer.',
                'variables' => [
                    'farmer_name' => $farmerName,
                    'voucher_code' => $voucherCode,
                    // Encrypted in the outbox until sent, wiped after, and
                    // masked in the SMS log: see OutboxService.
                    'pin' => ['description' => "The member's secret six-digit PIN", 'sample' => '582614', 'secret' => true],
                ],
            ],

            'LOGIN_CODE' => [
                'label' => 'Sign-in verification code',
                // The only trigger that travels both ways: SMS to someone
                // holding the redemption app, email to someone at the console.
                'channels' => [MessageChannel::SMS, MessageChannel::EMAIL],
                'default_subject' => '{code} is your E-Voucher sign-in code',
                // One hour, and that is generous: the code itself expires in
                // minutes. A sign-in code arriving the next day cannot be used
                // and reads as somebody else trying to get into the account -
                // which is exactly the alarm this trigger's warning line is
                // meant to raise honestly.
                'stale_after_hours' => 1,
                'description' => 'Sent to a user signing in from a device the platform does not recognise. '
                    .'Keep the warning line: it is how a clerk learns their password has leaked.',
                'default_body' => '{code} is your E-Voucher sign-in code. It expires in {minutes} minutes. '
                    .'If you did not try to sign in, tell your administrator - your password may be compromised.',
                'variables' => [
                    'code' => ['description' => 'The one-time sign-in code', 'sample' => '482913'],
                    'minutes' => ['description' => 'How long the code stays valid', 'sample' => '5'],
                ],
            ],
        ];
    }

    /**
     * Every trigger code in the catalog.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys($this->all());
    }

    public function has(?string $code): bool
    {
        return $code !== null && array_key_exists($code, $this->all());
    }

    /**
     * @return array{label: string, description: string, default_body: string, variables: array<string, VariableSpec>}|null
     */
    public function get(?string $code): ?array
    {
        return $this->all()[$code] ?? null;
    }

    /**
     * How long a queued message for this trigger stays worth sending, in hours.
     *
     * Per trigger because the answer genuinely differs: a sign-in code is
     * useless after an hour, while "your voucher is ready" is still worth
     * having a few days late. An unknown trigger falls back to the config
     * default rather than to "for ever" - a message nobody can place must not
     * be the one that gets sent regardless of age.
     */
    public function staleAfterHours(?string $code): int
    {
        $declared = $this->all()[$code]['stale_after_hours'] ?? null;

        return (int) ($declared ?? config('outbox.stale_after_hours', 168));
    }

    /**
     * Trigger code → freshness window in hours, for the whole catalog.
     *
     * Built once and handed to {@see OutboxMessage::scopeFresh}
     * so the age rule is one SQL pass rather than a check per row.
     *
     * @return array<string, int>
     */
    public function staleAfterHoursMap(): array
    {
        $map = [];
        foreach ($this->all() as $code => $_) {
            $map[$code] = $this->staleAfterHours($code);
        }

        return $map;
    }

    /**
     * @return array<string, VariableSpec>
     */
    public function variablesFor(?string $code): array
    {
        return $this->all()[$code]['variables'] ?? [];
    }

    /**
     * The variables of a trigger that must never be stored or logged in
     * clear, such as a PIN.
     *
     * @return list<string>
     */
    public function secretVariables(?string $code): array
    {
        return array_keys(array_filter(
            $this->variablesFor($code),
            fn (array $v): bool => (bool) ($v['secret'] ?? false),
        ));
    }

    /**
     * Variable name → sample value, for the live preview and test sends.
     *
     * @return array<string, string>
     */
    public function samplesFor(?string $code): array
    {
        return array_map(
            static fn (array $spec): string => $spec['sample'],
            $this->variablesFor($code),
        );
    }

    public function defaultBodyFor(?string $code): ?string
    {
        return $this->all()[$code]['default_body'] ?? null;
    }

    public function defaultSubjectFor(?string $code): ?string
    {
        return $this->all()[$code]['default_subject'] ?? null;
    }

    /**
     * Channels this trigger can travel on. Defaults to SMS — the channel every
     * beneficiary-facing message uses, since beneficiaries have handsets and
     * not inboxes.
     *
     * @return list<MessageChannel>
     */
    public function channelsFor(?string $code): array
    {
        return $this->all()[$code]['channels'] ?? [MessageChannel::SMS];
    }

    public function supportsChannel(?string $code, MessageChannel $channel): bool
    {
        return in_array($channel, $this->channelsFor($code), true);
    }

    /**
     * Placeholders used in a body that this trigger will never provide.
     *
     * An unknown trigger returns nothing rather than flagging everything: a
     * legacy row whose code has since left the catalog should stay editable,
     * not become unsaveable.
     *
     * @return list<string>
     */
    public function unknownPlaceholders(string $code, string ...$bodies): array
    {
        if (! $this->has($code)) {
            return [];
        }

        $used = [];
        foreach ($bodies as $body) {
            $used = array_merge($used, $this->placeholdersIn($body));
        }

        return array_values(array_diff(
            array_unique($used),
            array_keys($this->variablesFor($code)),
        ));
    }

    /**
     * Variables the trigger offers that a body does not use.
     *
     * Not an error — an author may deliberately leave the season out to save a
     * segment — but the builder surfaces it so dropping `{voucher_code}` by
     * accident is visible before it ships.
     *
     * @return list<string>
     */
    public function unusedVariables(string $code, string $body): array
    {
        if (! $this->has($code)) {
            return [];
        }

        return array_values(array_diff(
            array_keys($this->variablesFor($code)),
            $this->placeholdersIn($body),
        ));
    }

    /**
     * Every `{placeholder}` appearing in a body, in order of appearance.
     *
     * @return list<string>
     */
    public function placeholdersIn(string $body): array
    {
        preg_match_all(MessageTemplateService::PLACEHOLDER_PATTERN, $body, $matches);

        return $matches[1];
    }
}
