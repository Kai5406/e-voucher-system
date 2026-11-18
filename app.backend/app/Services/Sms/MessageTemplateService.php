<?php

namespace App\Services\Sms;

use App\Enums\SmsLanguage;
use App\Models\MessageTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auditor;
use App\Support\Sms\SmsTriggerCatalog;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything the template builder needs: resolve the right wording for a
 * trigger, render it, keep the table in step with the catalog, and refuse an
 * edit that would ship a broken message.
 */
class MessageTemplateService
{
    /**
     * The placeholder syntax, shared by the renderer, the validator, and the
     * builder UI so all three agree on what counts as a variable.
     *
     * Braces rather than a bare `:name`: a colon appears in ordinary message
     * text ("Entitlement: NPK 50kg") and the builder has to be able to tell an
     * author's punctuation from a substitution.
     */
    public const PLACEHOLDER_PATTERN = '/\{(\w+)\}/';

    public function __construct(private readonly SmsTriggerCatalog $catalog) {}

    /**
     * Substitute `{placeholders}` with values.
     *
     * An unknown key is left standing rather than blanked. A message that goes
     * out reading "Dear {farmer_name}" is obviously broken and gets reported in
     * minutes; one reading "Dear ," looks like a cosmetic glitch and survives a
     * whole season.
     *
     * @param  array<string, string|int|float|null>  $variables
     */
    public function render(string $body, array $variables = []): string
    {
        return preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            static fn (array $m): string => array_key_exists($m[1], $variables)
                ? (string) $variables[$m[1]]
                : $m[0],
            $body,
        ) ?? $body;
    }

    /**
     * The wording to use for a trigger, in the requested language.
     *
     * Falls back to English, then to any row for the code. A missing
     * translation must never stop a beneficiary being told their voucher was
     * redeemed — it just tells them in English.
     *
     * A translation that is switched off is treated as missing, not as
     * silence: only the English row can mute a trigger. Otherwise an admin
     * parking a half-typed Chichewa draft would stop every Chichewa farmer
     * being told anything at all.
     */
    public function resolve(string $code, ?string $language = null): ?MessageTemplate
    {
        $fallback = SmsLanguage::fallback()->value;
        $language ??= $fallback;

        $query = fn (string $lang) => MessageTemplate::query()
            ->where('code', $code)
            ->where('language', $lang);

        $translation = $language === $fallback ? null : $query($language)->where('is_active', true)->first();

        return $translation
            ?? $query($fallback)->first()
            ?? MessageTemplate::query()->where('code', $code)->first();
    }

    /**
     * Start a translation of a trigger. The row is created with the English
     * wording so the translator has the placeholders in front of them, and
     * it is switched OFF: until someone types the translation and turns it
     * on, that language keeps getting English.
     */
    public function createTranslation(string $code, SmsLanguage $language, ?User $actor = null): MessageTemplate
    {
        if ($this->catalog->get($code) === null) {
            throw ValidationException::withMessages(['code' => 'That is not a message trigger.']);
        }

        if ($language === SmsLanguage::fallback()) {
            throw ValidationException::withMessages([
                'language' => 'English is the base wording of every trigger, not a translation. Use "Sync triggers" to create it.',
            ]);
        }

        if (MessageTemplate::query()->where('code', $code)->where('language', $language->value)->exists()) {
            throw ValidationException::withMessages([
                'language' => 'This trigger already has a '.$language->label().' translation. Edit that one.',
            ]);
        }

        $base = $this->resolve($code);

        $template = MessageTemplate::create([
            'code' => $code,
            'language' => $language->value,
            'body' => $base?->body ?? $this->catalog->defaultBodyFor($code),
            'subject' => $base?->subject ?? ($this->catalog->get($code)['default_subject'] ?? null),
            'is_active' => false,
            'updated_by_id' => $actor?->getKey(),
        ]);

        Auditor::log('message_template.translation_started', $template, [
            'code' => $code,
            'language' => $language->value,
        ], $actor);

        return $template;
    }

    /**
     * Render a trigger straight from the stored template.
     *
     * Returns null when the trigger has no template or has been switched off —
     * both mean "do not send", and the caller logs why.
     *
     * @param  array<string, string|int|float|null>  $variables
     */
    public function renderTrigger(string $code, array $variables = [], ?string $language = null): ?string
    {
        $base = $this->resolve($code);

        if ($base === null) {
            // No row yet — a trigger added since the last sync, or a fresh
            // install. Fall back to the catalog's shipped wording rather than
            // dropping the message: a beneficiary going untold because an admin
            // has not pressed Sync is a far worse failure than slightly stale
            // wording. Returns null only for a code that is not a trigger at all.
            return ($default = $this->catalog->defaultBodyFor($code)) === null
                ? null
                : $this->render($default, $variables);
        }

        // An explicitly deactivated trigger means "do not send" — the one case
        // where silence is the intended behaviour. The switch is the English
        // row: off there is off in every language.
        if (! $base->is_active) {
            return null;
        }

        return $this->render($this->resolve($code, $language)->body, $variables);
    }

    /**
     * Render a trigger with the catalog's sample values — the builder preview
     * and the `sms:test` command both use this.
     */
    public function preview(string $code, ?string $body = null): string
    {
        $body ??= $this->resolve($code)?->body ?? $this->catalog->defaultBodyFor($code) ?? '';

        return $this->render($body, $this->catalog->samplesFor($code));
    }

    /**
     * What one rendered message will cost to send.
     *
     * GSM-7 fits 160 characters in a single segment, but a multipart message
     * spends 7 bits per segment on the join, leaving 153. At national scale the
     * difference between a 160- and a 161-character template is the entire SMS
     * budget doubling, so the builder shows this before anyone saves.
     *
     * @return array{characters: int, segments: int, encoding: string}
     */
    public function segmentation(string $rendered): array
    {
        $characters = mb_strlen($rendered);

        // Any character outside the GSM-7 alphabet forces the whole message to
        // UCS-2, which drops the limits to 70 / 67. Curly quotes pasted from a
        // word processor are the usual culprit.
        $isGsm7 = preg_match('/^[\x{0020}-\x{007E}\x{00A0}-\x{00FF}\n\r]*$/u', $rendered) === 1;

        [$single, $multi] = $isGsm7 ? [160, 153] : [70, 67];

        return [
            'characters' => $characters,
            'segments' => $characters <= $single ? max(1, (int) ceil($characters / $single)) : (int) ceil($characters / $multi),
            'encoding' => $isGsm7 ? 'GSM-7' : 'UCS-2',
        ];
    }

    /**
     * Save new wording for a trigger.
     *
     * Rejects placeholders the trigger will never supply. Without that check an
     * editor can ship `{farmer_nmae}` to every beneficiary in the country, and
     * nothing downstream would notice — the renderer leaves unknown keys alone
     * precisely so the breakage is visible, but visible after the fact is too
     * late when each send costs money.
     */
    public function updateBody(
        MessageTemplate $template,
        string $body,
        ?User $actor = null,
        ?bool $isActive = null,
        ?string $subject = null,
    ): MessageTemplate {
        // The subject is rendered with the same variables, so it needs the same
        // guard — an unknown placeholder in a subject line ships just as far.
        $unknown = $this->catalog->unknownPlaceholders($template->code, $body, $subject ?? '');

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'body' => 'The "'.($this->catalog->get($template->code)['label'] ?? $template->code)
                    .'" trigger does not provide: {'.implode('}, {', $unknown).'}. '
                    .'Use only the variables listed for this trigger.',
            ]);
        }

        Auditor::track($template);

        $template->body = $body;
        if ($subject !== null) {
            $template->subject = $subject;
        }
        if ($isActive !== null) {
            $template->is_active = $isActive;
        }
        $template->updated_by_id = $actor?->getKey();
        $template->save();

        Auditor::logChange(
            'message_template.updated',
            $template,
            only: ['body', 'subject', 'is_active'],
            extraMeta: ['code' => $template->code, 'language' => $template->language->value],
            actor: $actor,
        );

        return $template;
    }

    /**
     * Put a trigger's wording back to the shipped default.
     */
    public function resetToDefault(MessageTemplate $template, ?User $actor = null): MessageTemplate
    {
        $default = $this->catalog->defaultBodyFor($template->code);

        if ($default === null) {
            throw ValidationException::withMessages([
                'code' => 'This trigger is no longer in the catalog, so it has no default to restore.',
            ]);
        }

        return $this->updateBody(
            $template,
            $default,
            $actor,
            subject: $this->catalog->defaultSubjectFor($template->code),
        );
    }

    /**
     * The rendered subject line for an email, or null for a channel that has
     * no such concept.
     *
     * @param  array<string, string|int|float|null>  $variables
     */
    public function renderSubject(string $code, array $variables = [], ?string $language = null): ?string
    {
        $subject = $this->resolve($code, $language)?->subject
            ?? $this->catalog->defaultSubjectFor($code);

        return $subject === null ? null : $this->render($subject, $variables);
    }

    /**
     * Mirror the catalog into the table: create a missing English row for every
     * trigger, leave existing wording untouched, and report rows whose trigger
     * has left the catalog.
     *
     * Idempotent, and deliberately non-destructive — an orphan is reported, not
     * deleted, because deleting it would silently throw away wording someone
     * wrote. Removing the row is a decision for a human.
     *
     * @return array{created: int, orphaned: list<string>, total: int}
     */
    public function sync(): array
    {
        // With no office set (the boot script, a seeder) every office gets
        // the catalog's templates. Each office edits its own wording after.
        if (Tenancy::id() === null) {
            return $this->syncEveryOffice();
        }

        return DB::transaction(function (): array {
            $created = 0;
            $fallback = SmsLanguage::fallback()->value;

            foreach ($this->catalog->all() as $code => $trigger) {
                $exists = MessageTemplate::query()
                    ->where('code', $code)
                    ->where('language', $fallback)
                    ->exists();

                if (! $exists) {
                    MessageTemplate::create([
                        'code' => $code,
                        'language' => $fallback,
                        'body' => $trigger['default_body'],
                        'subject' => $trigger['default_subject'] ?? null,
                        'is_active' => true,
                    ]);
                    $created++;
                }

                // Backfill a subject onto rows created before the trigger had
                // one — a column added after the fact would otherwise stay null
                // on every existing install. Only when null, so an edited
                // subject is never clobbered.
                if (($subject = $trigger['default_subject'] ?? null) !== null) {
                    MessageTemplate::query()
                        ->where('code', $code)
                        ->whereNull('subject')
                        ->update(['subject' => $subject]);
                }
            }

            $orphaned = MessageTemplate::query()
                ->whereNotIn('code', $this->catalog->codes())
                ->pluck('code')
                ->unique()
                ->values()
                ->all();

            return [
                'created' => $created,
                'orphaned' => $orphaned,
                'total' => MessageTemplate::count(),
            ];
        });
    }

    /**
     * @return array{created: int, orphaned: list<string>, total: int}
     */
    private function syncEveryOffice(): array
    {
        $sum = ['created' => 0, 'orphaned' => [], 'total' => 0];

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $one = Tenancy::runAs($tenantId, fn (): array => $this->sync());
            $sum['created'] += $one['created'];
            $sum['total'] += $one['total'];
            $sum['orphaned'] = array_values(array_unique([...$sum['orphaned'], ...$one['orphaned']]));
        }

        return $sum;
    }
}
