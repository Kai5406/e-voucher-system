<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Group Village Head — the customary tier below a Traditional Authority.
 * Each GVH has many villages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_village_heads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ta_id')
                ->constrained('traditional_authorities')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->timestamps();

            $table->index(['ta_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_village_heads');
    }
};
