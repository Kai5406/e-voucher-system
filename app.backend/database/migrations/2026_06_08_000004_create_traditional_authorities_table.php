<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Traditional Authority — the customary/political tier under a district.
 * Sibling of EPA in the data model (TA-tree is admin, EPA-tree is
 * agricultural extension). Has many GVHs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traditional_authorities', function (Blueprint $table) {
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
        Schema::dropIfExists('traditional_authorities');
    }
};
