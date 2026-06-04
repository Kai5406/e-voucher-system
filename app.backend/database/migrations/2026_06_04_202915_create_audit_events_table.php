<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit events table — every consequential action gets a row here:
     *   farmer.validated, voucher.allocated, role.created, role.permission_toggled, …
     *
     * Subject is polymorphic so we can target farmers, vouchers, roles, users,
     * dealers — anything. We also denormalize a `subject_label` so the audit
     * row remains readable after the subject is deleted.
     */
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('action', 64)->index();

            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('subject_type')->nullable();
            $table->uuid('subject_id')->nullable();
            $table->string('subject_label')->nullable();

            $table->json('meta')->nullable();

            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
