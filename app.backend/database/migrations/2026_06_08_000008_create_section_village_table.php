<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Section ↔ Village pivot. Sparse: only ~15% of villages in scope have a
 * recorded section. The product layer treats `section_id` as nullable on
 * operational records (farmer/group/dealer) — when a village has no pivot
 * row, the UI offers any section of the district's EPAs as a fallback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('section_village', function (Blueprint $table) {
            $table->foreignUuid('section_id')
                ->constrained('sections')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('village_id')
                ->constrained('villages')
                ->cascadeOnUpdate()->cascadeOnDelete();

            $table->primary(['section_id', 'village_id']);
            $table->index('village_id'); // reverse lookup: sections-for-village
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('section_village');
    }
};
