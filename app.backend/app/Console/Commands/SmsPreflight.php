<?php

namespace App\Console\Commands;

use App\Contracts\SmsGateway;
use App\Enums\MessageChannel;
use App\Enums\OutboxMessageStatus;
use App\Models\MessageTemplate;
use App\Models\OutboxMessage;
use App\Services\Sms\NotificationDispatcher;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Console\Command;

/**
 * The checklist to run before pointing this platform at a real carrier.
 *
 * Phase 5 was planned as "SMS becomes a config change", and the transport was
 * indeed finished long ago. What was not finished was the switch itself being
 * safe to throw, and the reason is the outbox's durability: a message queues
 * inside the transaction of the event that caused it and then waits. With
 * `SMS_GATEWAY=log` it waits for ever.
 *
 * So the dangerous moment in this programme is not a bug. It is somebody
 * editing one line of `.env` on a machine that has been collecting messages
 * since August, and the scheduler delivering all of them a minute later to
 * real handsets, on live airtime, about a season that has closed.
 *
 * This command exists so that moment is a thing somebody looked at first. It
 * sends nothing and changes nothing. It prints what the next run would do and
 * exits non-zero if any of it needs a decision.
 */
class SmsPreflight extends Command
{
    protected $signature = 'sms:preflight
                            {--gateway= : Report as if this gateway were active (africastalking|dialo|meticket|log)}';

    protected $description = 'Report whether SMS is safe to switch on, and what the next outbox run would send';

    public function handle(
        NotificationDispatcher $dispatcher,
        SmsTriggerCatalog $triggers,
    ): int {
        if ($gateway = $this->option('gateway')) {
            // Resolved from config at bind time, so this redirects the whole
            // report to the gateway somebody is about to switch to - which is
            // the one they want the answer about.
            config(['sms.gateway' => $gateway]);
        }

        /** @var SmsGateway $sms */
        $sms = app(SmsGateway::class);

        $active = (string) config('sms.gateway');
        $enabled = (bool) config('sms.enabled');
        $outboxOn = (bool) config('outbox.enabled', true);
        $configured = $sms->isConfigured();
        $isLive = $active !== 'log';

        $this->newLine();
        $this->components->info('SMS preflight — nothing is sent and nothing is changed');

        /* ── The transport ───────────────────────────────────────────────── */

        $this->components->twoColumnDetail('<options=bold>Transport</>', '');
        $this->components->twoColumnDetail('  Gateway', $active.($isLive ? ' <fg=yellow>(real carrier)</>' : ' <fg=gray>(writes to a log, sends nothing)</>'));
        $this->components->twoColumnDetail('  Credentials', $configured ? '<fg=green>configured</>' : '<fg=red>MISSING</>');
        $this->components->twoColumnDetail('  sms.enabled', $enabled ? 'true' : '<fg=yellow>false — nothing is handed to a gateway</>');
        $this->components->twoColumnDetail('  outbox.enabled', $outboxOn ? 'true' : '<fg=yellow>false — the processor is paused</>');

        // A number round-trip, because the normaliser is the one piece that
        // fails quietly: a wrong country code produces a plausible E.164
        // number that belongs to somebody else entirely.
        $sample = $dispatcher->normalize('0888123456');
        $this->components->twoColumnDetail(
            '  0888123456 becomes',
            $sample ?? '<fg=red>could not be normalised — check SMS_COUNTRY_CODE</>',
        );

        /* ── The wording ─────────────────────────────────────────────────── */

        $this->newLine();
        $this->components->twoColumnDetail('<options=bold>Wording</>', '');

        $missing = [];
        foreach ($triggers->codes() as $code) {
            $exists = MessageTemplate::query()->where('code', $code)->exists();
            if (! $exists) {
                $missing[] = $code;
            }
        }

        $this->components->twoColumnDetail(
            '  Templates in the database',
            $missing === []
                ? '<fg=green>all '.count($triggers->codes()).' triggers present</>'
                : '<fg=red>missing: '.implode(', ', $missing).'</> — run sms:sync-templates',
        );

        /* ── The backlog: the part that actually bites ───────────────────── */

        $this->newLine();
        $this->components->twoColumnDetail('<options=bold>What the next run would do</>', '');

        $maxAttempts = (int) config('outbox.max_attempts', 8);

        $staleRows = OutboxMessage::query()->staleQueued()->get();
        $stale = $staleRows->count();
        $dueRows = OutboxMessage::query()->due($maxAttempts)->get();
        $dueSms = $dueRows->where('channel', MessageChannel::SMS)->count();
        $dueOther = $dueRows->count() - $dueSms;

        $this->components->twoColumnDetail('  Would be sent now (SMS)', (string) $dueSms);
        $this->components->twoColumnDetail('  Would be sent now (other channels)', (string) $dueOther);
        $this->components->twoColumnDetail(
            '  Would be retired as too old',
            $stale > 0 ? "<fg=yellow>{$stale}</>" : '0',
        );

        if ($stale > 0) {
            $oldest = (int) $staleRows->max(fn (OutboxMessage $m): int => $m->ageInHours());
            $this->components->twoColumnDetail('  Oldest of those', round($oldest / 24, 1).' days');

            $this->newLine();
            $this->line('  <fg=gray>By trigger:</>');
            foreach ($staleRows->groupBy('template_code') as $code => $rows) {
                $this->components->twoColumnDetail(
                    "    {$code}",
                    $rows->count().' stale · window '.$triggers->staleAfterHours((string) $code).'h',
                );
            }
        }

        $queued = OutboxMessage::query()
            ->where('state', OutboxMessageStatus::PENDING)
            ->count();
        $problems = OutboxMessage::query()
            ->whereIn('state', OutboxMessageStatus::needingAttention())
            ->count();

        $this->newLine();
        $this->components->twoColumnDetail('  Pending in total', (string) $queued);
        $this->components->twoColumnDetail(
            '  Needing a human (failed / exhausted / unreachable)',
            $problems > 0 ? "<fg=yellow>{$problems}</>" : '0',
        );

        /* ── The verdict ─────────────────────────────────────────────────── */

        $this->newLine();

        $blockers = [];
        if ($isLive && ! $configured) {
            $blockers[] = "Gateway [{$active}] has no credentials. It would queue everything and send nothing.";
        }
        if ($isLive && $dueSms > 0) {
            $blockers[] = "{$dueSms} SMS would go out on the next scheduler tick, within a minute of the switch. "
                .'Read them first: php artisan outbox:process --dry-run';
        }

        $notes = [];
        if ($stale > 0) {
            $notes[] = "{$stale} message(s) are too old to send and would be retired, not delivered. "
                .'That is the intended behaviour; it also tells you the gateway has been off for a while.';
        }
        if (! $enabled) {
            $notes[] = 'sms.enabled is false, so nothing reaches a gateway whatever SMS_GATEWAY says. '
                .'Both have to be right.';
        }
        if (! $outboxOn) {
            $notes[] = 'outbox.enabled is false, so the processor is paused and nothing moves at all.';
        }
        if (! $isLive) {
            $notes[] = 'The log driver is active, so this is a rehearsal. Re-run with '
                .'--gateway=africastalking to see what going live would do.';
        }

        foreach ($notes as $note) {
            $this->components->warn($note);
        }

        if ($blockers !== []) {
            foreach ($blockers as $blocker) {
                $this->components->error($blocker);
            }

            // Non-zero so this can gate a deploy step. "Needs a decision" is
            // not the same as "broken", but it must not pass silently.
            return self::FAILURE;
        }

        $this->components->success(
            $isLive
                ? 'Safe to switch on: credentials present and no backlog waiting to fire.'
                : 'Nothing blocking. Still on the log driver — no airtime is being spent.'
        );

        return self::SUCCESS;
    }
}
