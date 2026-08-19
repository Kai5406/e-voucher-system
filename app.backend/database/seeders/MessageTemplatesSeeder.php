<?php

namespace Database\Seeders;

use App\Services\Sms\MessageTemplateService;
use Illuminate\Database\Seeder;

/**
 * Create an editable template row for every trigger in the catalog.
 *
 * Delegates to the same sync the Sync button and `sms:sync-templates` use, so
 * there is one code path that decides what a fresh install starts with.
 */
class MessageTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $result = app(MessageTemplateService::class)->sync();

        $this->command?->info("Message templates: {$result['created']} created, {$result['total']} total.");
    }
}
