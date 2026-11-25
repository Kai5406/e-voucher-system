<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pairs collect together (2026-11-25).
 *
 * Under PMU's shared serials two members hold one number. The office may
 * require both to be present: each passes their own PIN and fingerprint
 * check, and only then is either served. A pair pass is the server's record
 * that both checks passed at this counter, for this user, a moment ago.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redemption_pair_passes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('voucher_number', 40);
            // Every member the pass covers, by voucher id.
            $table->json('voucher_ids');
            $table->foreignUuid('issued_to_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['tenant_id', 'voucher_number']);
        });

        // Office separation in the database itself, as for every office
        // table (2026_11_19_120000_add_office_row_security).
        if (DB::getDriverName() === 'pgsql') {
            $rule = "(coalesce(current_setting('app.tenant_id', true), '') = '' "
                ."OR tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)";
            DB::statement('ALTER TABLE redemption_pair_passes ENABLE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY office_isolation ON redemption_pair_passes USING {$rule} WITH CHECK {$rule}");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('redemption_pair_passes');
    }
};
