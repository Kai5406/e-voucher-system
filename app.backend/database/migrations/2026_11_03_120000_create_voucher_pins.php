<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A secret PIN per voucher, so per member: two members share a printed
 * voucher number, and the PIN is what is theirs alone.
 *
 * Only a hash is kept. The PIN itself exists in one SMS and nowhere else:
 * not here, not in the outbox once sent, not in the SMS log. A lost PIN is
 * replaced, never read back.
 *
 * Three wrong tries lock the voucher until midnight (Malawi time). The
 * fingerprint stays the main proof at the counter; the PIN is the second.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_pins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->string('pin_hash');
            $table->timestamp('issued_at');
            $table->foreignUuid('issued_by_id')->nullable()->constrained('users')->nullOnDelete();
            // allocated | reset | reissued
            $table->string('reason', 20);
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('last_failed_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::table('redemptions', function (Blueprint $table) {
            // Whether the member's PIN was checked on this hand-over. False is
            // not a failure: the PIN is required only once the switch is on.
            $table->boolean('pin_verified')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('redemptions', function (Blueprint $table) {
            $table->dropColumn('pin_verified');
        });

        Schema::dropIfExists('voucher_pins');
    }
};
