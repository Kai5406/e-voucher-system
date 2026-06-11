<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Village — the leaf of the customary tier. ~10,000 rows in scope.
 * Linked to one or more agricultural sections via the section_village pivot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('villages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('gvh_id')
                ->constrained('group_village_heads')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->timestamps();

            $table->index(['gvh_id', 'name']);
            $table->index('name'); // type-ahead search across the whole list
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('villages');
    }
};
