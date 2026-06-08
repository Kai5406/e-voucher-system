<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference table — 28 Malawi districts. Seeded once from
 * `database/data/districts.csv` (vote codes + district codes assigned by the
 * Ministry of Finance for budget tracking). Operational tables (groups,
 * agro_dealers, farmer demographics) will FK against this in Phase 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('districts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 8)->unique();
            $table->string('vote_code', 8)->unique();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('districts');
    }
};
