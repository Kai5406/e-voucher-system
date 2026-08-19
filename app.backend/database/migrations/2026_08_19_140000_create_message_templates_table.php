<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The editable wording behind each SMS trigger.
 *
 * Only the wording lives here. Which triggers exist, and which variables each
 * one supplies, stay in App\Support\Sms\SmsTriggerCatalog — a template author
 * cannot invent a trigger, because nothing in the code would ever fire it.
 *
 * One row per (code, language). English is guaranteed present for every trigger
 * by the catalog sync, so a missing translation degrades to English rather than
 * blocking the message.
 *
 * `is_active` lets an administrator silence one trigger — a season where
 * cancellation notices are handled by field staff instead — without editing
 * code or switching off SMS globally.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('code', 60);
            $table->string('language', 8)->default('en');

            $table->text('body');
            $table->boolean('is_active')->default(true);

            // Who last touched the wording. A message that went out badly worded
            // is a support incident, and the first question is always who changed it.
            $table->foreignUuid('updated_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->unique(['code', 'language']);
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};
