<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-time-code challenges standing between a correct password and a token.
 *
 * A row is created when someone proves the password from a device we do not
 * recognise. Until it is consumed, no access token exists — the password alone
 * buys nothing.
 *
 * `code_hash`, never the code: this table is readable by anyone with database
 * access, and a plaintext column would hand them every in-flight login. The
 * same reason `attempts` is here rather than in the cache — a six-digit code is
 * guessable in a million tries, so the counter has to survive a cache flush.
 *
 * `device_id` records which device the challenge would authorise. It is checked
 * again at verification, so a code phished from a clerk cannot be replayed from
 * a different handset.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();

            $table->string('channel', 8);          // SMS | EMAIL
            $table->string('destination', 191);    // the number/address the code went to
            $table->string('code_hash');

            $table->string('device_id', 64)->nullable();

            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();

            // Kept for the audit trail: a burst of challenges from one IP for
            // different accounts is credential stuffing, and it is only visible
            // if the origin is recorded per challenge.
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamps();

            $table->index(['user_id', 'consumed_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_challenges');
    }
};
