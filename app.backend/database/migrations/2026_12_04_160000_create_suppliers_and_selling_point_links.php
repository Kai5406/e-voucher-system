<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agro-dealers and their selling points (2026-12-04), as FISP does it.
 *
 * An agro-dealer is the company (SFFRFM). A selling point is a place where
 * vouchers are redeemed, with one Dealer user at the counter. Until now the
 * console had only the place, called an "agro-dealer"; those rows are the
 * selling points and stay in `agro_dealers`, so no redemption moves.
 *
 * The company is `suppliers`, FISP's name. A point can sell for more than
 * one company (a shared market), so the link is many-to-many. A redemption
 * records the company it was for, next to the point it was made at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('supplier_selling_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignUuid('agro_dealer_id')->constrained('agro_dealers')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['supplier_id', 'agro_dealer_id']);
        });

        Schema::table('redemptions', function (Blueprint $table) {
            $table->foreignUuid('supplier_id')->nullable()->after('agro_dealer_id')
                ->constrained('suppliers')->nullOnDelete();
        });

        // Office separation in the database itself, as for every office
        // table (2026_11_19_120000_add_office_row_security).
        if (DB::getDriverName() === 'pgsql') {
            $rule = "(coalesce(current_setting('app.tenant_id', true), '') = '' "
                ."OR tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)";
            foreach (['suppliers', 'supplier_selling_points'] as $name) {
                DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
                DB::statement("CREATE POLICY office_isolation ON {$name} USING {$rule} WITH CHECK {$rule}");
            }
        }
    }

    public function down(): void
    {
        Schema::table('redemptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::dropIfExists('supplier_selling_points');
        Schema::dropIfExists('suppliers');
    }
};
