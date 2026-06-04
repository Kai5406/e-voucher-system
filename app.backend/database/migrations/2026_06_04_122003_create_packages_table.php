<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('season_id')->constrained('seasons')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 16); // FERTILIZER | SEEDS | COMBO
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['season_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
