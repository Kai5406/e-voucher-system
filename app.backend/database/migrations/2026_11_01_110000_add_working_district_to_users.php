<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The district a field officer works in.
 *
 * Set by the office on the web console. The handset follows it and the
 * officer cannot change it there. A handset whose officer has none yet may
 * set it once; after that only the console changes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('working_district_id')->nullable()->after('user_type')
                ->constrained('districts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('working_district_id');
        });
    }
};
