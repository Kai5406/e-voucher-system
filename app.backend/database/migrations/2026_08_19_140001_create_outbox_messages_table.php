<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transactional outbox for outbound messages.
 *
 * A row is written in the SAME database transaction as the business event that
 * caused it. That is the whole point: if the voucher allocation rolls back, the
 * intent to notify rolls back with it, and no beneficiary is told about a
 * voucher that does not exist. A queue push cannot give that guarantee, because
 * the queue is not in the transaction.
 *
 * It is also the operator's view of the world. `state`, `attempts`,
 * `next_attempt_at`, and `error` are here rather than in a worker's memory so
 * "did this farmer get their code?" is answerable from the admin UI at 6pm on a
 * Friday, and a stuck message can be retried by hand.
 *
 * Variables are stored rather than the rendered body: re-rendering at send time
 * means a wording correction reaches messages already queued, and it keeps one
 * copy of the text instead of a hundred thousand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('template_code', 60);
            $table->string('language', 8)->nullable();
            $table->string('recipient', 32);
            $table->json('variables')->nullable();

            // What caused this message. Lets an investigator pivot from a
            // voucher to every notification it produced, and back.
            $table->string('correlation_type', 40)->nullable();
            $table->uuid('correlation_id')->nullable();

            $table->string('state', 16)->default('PENDING');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('error', 500)->nullable();

            // Set once the gateway accepts it; the delivery outcome then lives
            // on sms_logs, keyed by this same provider message ID.
            $table->string('provider_message_id')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            // The processor's hot path: "give me due work, oldest first".
            $table->index(['state', 'next_attempt_at']);
            $table->index(['correlation_type', 'correlation_id']);
            $table->index('template_code');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_messages');
    }
};
