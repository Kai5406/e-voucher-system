<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PMU, November 2026: "Group size should be open". A group has no member
 * limit unless one is set on purpose; null means no limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_members')->nullable()->default(null)->change();
        });

        DB::table('groups')->update(['max_members' => null]);
    }

    public function down(): void
    {
        DB::table('groups')->whereNull('max_members')->update(['max_members' => 32000]);

        Schema::table('groups', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_members')->default(25)->change();
        });
    }
};
