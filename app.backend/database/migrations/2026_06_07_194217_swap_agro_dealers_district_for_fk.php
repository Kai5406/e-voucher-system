<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mirror of the groups district FK swap. Free-text `district` becomes a FK
 * into the `districts` reference table; unrecognised values are left as
 * NULL for the operator to fix in the UI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->foreignUuid('district_id')->nullable()->after('shop_code')
                ->constrained('districts')->nullOnDelete();
        });

        $districts = DB::table('districts')
            ->select('id', 'name')
            ->get()
            ->keyBy(fn ($d) => strtolower(trim($d->name)));

        DB::table('agro_dealers')->orderBy('id')->lazyById(200)->each(function ($row) use ($districts) {
            $districtKey = strtolower(trim((string) ($row->district ?? '')));
            $districtId = $districts->get($districtKey)?->id;
            if ($districtId !== null) {
                DB::table('agro_dealers')->where('id', $row->id)->update(['district_id' => $districtId]);
            }
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            try {
                $table->dropIndex(['district', 'epa']);
            } catch (Throwable) {
            }
            $table->dropColumn('district');
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->index(['district_id', 'epa']);
        });
    }

    public function down(): void
    {
        Schema::table('agro_dealers', function (Blueprint $table) {
            try {
                $table->dropIndex(['district_id', 'epa']);
            } catch (Throwable) {
            }
            $table->string('district')->nullable();
        });

        DB::table('agro_dealers')->orderBy('id')->lazyById(200)->each(function ($row) {
            $name = $row->district_id
                ? DB::table('districts')->where('id', $row->district_id)->value('name')
                : null;
            DB::table('agro_dealers')->where('id', $row->id)->update(['district' => $name]);
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('district_id');
            $table->index(['district', 'epa']);
        });
    }
};
