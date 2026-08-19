<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every outbound SMS gets a row here, written before the gateway is called and
 * closed with the outcome — so an unanswered "I never got my alert" complaint
 * can be settled from the platform rather than from a provider's dashboard.
 *
 * `gateway` records which driver carried the message: the active gateway can
 * change between seasons, and a delivery receipt arriving weeks later must be
 * parsed by the driver that actually sent it, not by whichever one is current.
 *
 * `voucher_id` / `farmer_id` are the correlation columns — they make
 * "show me every alert this beneficiary received" a single query instead of a
 * scan over message bodies. Both null on delete: an SMS that went out is a fact
 * about the past and must survive the deletion of its subject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('recipient', 32);
            $table->string('message', 1000);
            $table->string('template_code', 40)->nullable();
            $table->string('gateway', 40)->nullable();

            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('farmer_id')->nullable()->constrained('farmers')->nullOnDelete();

            // Provider message ID — the key delivery receipts correlate on.
            $table->string('message_id')->nullable();

            // Raw provider status kept verbatim for support escalations, next to
            // the normalized lifecycle the rest of the platform reasons about.
            $table->string('status')->nullable();
            $table->integer('status_code')->nullable();
            $table->string('delivery_status', 20)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->string('cost')->nullable();
            $table->decimal('cost_value', 12, 4)->nullable();
            $table->string('currency', 8)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index('message_id');
            $table->index('delivery_status');
            $table->index('recipient');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
    }
};
