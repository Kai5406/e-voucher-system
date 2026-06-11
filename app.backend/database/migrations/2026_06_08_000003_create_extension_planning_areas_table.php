<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extension Planning Area — the Ministry of Agriculture's field unit, one
 * level below district. Each EPA has many sections; a section is the
 * granular tag a farmer registers under.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extension_planning_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('district_id')
                ->constrained('districts')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->timestamps();

            $table->index(['district_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extension_planning_areas');
    }
};
