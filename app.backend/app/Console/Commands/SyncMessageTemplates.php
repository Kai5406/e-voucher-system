<?php

namespace App\Console\Commands;

use App\Services\Sms\MessageTemplateService;
use Illuminate\Console\Command;

/**
 * Mirror the SMS trigger catalog into the message_templates table.
 *
 * Run after adding a trigger. Safe to run repeatedly: it only creates missing
 * rows and never overwrites wording someone has edited.
 */
class SyncMessageTemplates extends Command
{
    protected $signature = 'sms:sync-templates';

    protected $description = 'Create message templates for any new SMS trigger in the catalog';

    public function handle(MessageTemplateService $templates): int
    {
        $result = $templates->sync();

        $this->components->info("Created {$result['created']} template(s). {$result['total']} total.");

        if ($result['orphaned'] !== []) {
            // Reported, never deleted — the row holds wording a human wrote, and
            // throwing that away silently is not the command's call to make.
            $this->components->warn(
                'These templates have no matching trigger in the catalog and will never fire: '
                .implode(', ', $result['orphaned'])
            );
        }

        return self::SUCCESS;
    }
}
