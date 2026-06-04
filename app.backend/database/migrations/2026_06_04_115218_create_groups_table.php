<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('group_code')->unique();
            $table->string('name');
            $table->string('type', 16); // CLUB | COOP
            $table->string('district');
            $table->string('epa');
            $table->string('section')->nullable();
            $table->string('leader_name');
            $table->string('leader_national_id');
            $table->string('leader_phone');
            $table->string('leader_thumb_ref')->nullable();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('status', 16)->default('ACTIVE'); // ACTIVE | SUSPENDED
            $table->unsignedSmallInteger('max_members')->default(25);
            $table->foreignUuid('registered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['district', 'epa']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('groups');
    }
};
