<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agro_dealers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('shop_code')->unique();
            $table->string('shop_name');
            $table->string('owner_name');
            $table->string('district');
            $table->string('epa');
            $table->string('section')->nullable();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('device_type', 16); // SMARTPHONE | USSD
            $table->string('accreditation_status', 16)->default('PENDING'); // PENDING | ACCREDITED | REVOKED
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignUuid('registered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['district', 'epa']);
            $table->index('accreditation_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agro_dealers');
    }
};
