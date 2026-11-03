<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The office has looked for this farmer on PMU's list and they are not on it.
 *
 * So the matching queue drains: a farmer with no list line and no check is
 * still to be looked at; one with a check has been, and the note says why
 * they are not on the list. Undone by clearing the three columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->timestamp('roster_checked_at')->nullable();
            $table->foreignUuid('roster_checked_by_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->text('roster_check_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('roster_checked_by_id');
            $table->dropColumn(['roster_checked_at', 'roster_check_note']);
        });
    }
};
