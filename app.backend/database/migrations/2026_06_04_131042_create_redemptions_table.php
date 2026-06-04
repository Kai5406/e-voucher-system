<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redemptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('agro_dealer_id')->constrained('agro_dealers')->cascadeOnDelete();
            $table->foreignUuid('redeemed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 16)->default('WEB'); // WEB | USSD | APP
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('redeemed_at');
            $table->timestamps();

            $table->index('agro_dealer_id');
            $table->index('redeemed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redemptions');
    }
};
