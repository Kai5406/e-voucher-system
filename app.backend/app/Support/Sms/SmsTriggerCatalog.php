<?php

namespace App\Support\Sms;

use App\Enums\MessageChannel;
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
                'description' => 'Sent the moment a voucher is allocated to a beneficiary. '
                    .'For most beneficiaries this message IS the voucher — there is no paper and no app — '
                    .'so it must carry both the code and the entitlement.',
                'default_body' => 'Dear {farmer_name}, your FISP voucher is {voucher_code}. Entitlement: {entitlement}. '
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
                'description' => 'Sent when a voucher is cancelled, so the beneficiary does not travel to a shop '
                    .'with a voucher that will be refused on arrival.',
                'default_body' => 'Dear {farmer_name}, FISP voucher {voucher_code} has been cancelled and can no longer '
                    .'be redeemed. Contact your extension officer for details.',
                'variables' => [
                    'farmer_name' => $farmerName,
                    'voucher_code' => $voucherCode,
                ],
            ],

            'LOGIN_CODE' => [
                'label' => 'Sign-in verification code',
                // The only trigger that travels both ways: SMS to someone
                // holding the redemption app, email to someone at the console.
                'channels' => [MessageChannel::SMS, MessageChannel::EMAIL],
                'default_subject' => '{code} is your E-Voucher sign-in code',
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
     * @return array<string, VariableSpec>
     */
    public function variablesFor(?string $code): array
    {
        return $this->all()[$code]['variables'] ?? [];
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
