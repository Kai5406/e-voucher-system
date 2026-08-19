<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bring email into the outbox alongside SMS.
 *
 * Email was previously sent inline from the request, which meant it was the one
 * notification nobody could see the status of, retry, or hold during an outage.
 * Putting it in the same queue gives every notification one status view and one
 * retry path, regardless of how it travels.
 *
 * `subject` lives on the template rather than in code so an email's subject
 * line is editable in the builder like everything else — an email with a
 * hard-coded subject is half-editable, which is worse than either extreme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->string('channel', 8)->default('SMS')->after('template_code');
        });

        Schema::table('message_templates', function (Blueprint $table) {
            $table->string('subject', 191)->nullable()->after('body');
        });

        // The processor asks for due work per channel — an unconfigured SMS
        // gateway must not hold up email.
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->index(['channel', 'state']);
        });
    }

    public function down(): void
    {
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->dropIndex(['channel', 'state']);
            $table->dropColumn('channel');
        });

        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropColumn('subject');
        });
    }
};
