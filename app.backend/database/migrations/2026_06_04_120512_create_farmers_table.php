<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farmers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('farmer_code')->unique();
            $table->foreignUuid('group_id')->constrained('groups')->cascadeOnDelete();
            $table->string('full_name');
            $table->string('national_id')->unique();
            $table->string('phone');
            $table->string('gender', 8); // M | F
            $table->unsignedSmallInteger('age');
            $table->unsignedSmallInteger('household_size')->default(1);
            $table->decimal('farm_size_ha', 8, 2)->nullable();
            $table->string('disability_status', 16)->default('NONE'); // NONE | MILD | MODERATE | SEVERE
            $table->string('thumb_ref')->nullable();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('validation_status', 16)->default('PENDING'); // PENDING|VALIDATED|REJECTED|DEREGISTERED
            $table->text('validation_note')->nullable();
            $table->foreignUuid('validated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('registered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('group_id');
            $table->index('validation_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farmers');
    }
};
