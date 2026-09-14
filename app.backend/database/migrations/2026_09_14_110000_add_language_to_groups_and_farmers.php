<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The language a beneficiary is texted in.
 *
 * It lives on the group, because a group is registered in one place and its
 * members share a language; a farmer may override it. The value is an
 * `SmsLanguage` code and is only ever used to pick which translation of a
 * message template to send — a missing translation still goes out in English.
 *
 * Every group that exists before this runs gets Chichewa, spelled out here as
 * a literal rather than read from the enum so the migration always does the
 * same thing. Farmers start with nothing set, which means "as the group".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->string('language', 8)->default('ny')->after('type');
        });

        Schema::table('farmers', function (Blueprint $table): void {
            $table->string('language', 8)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table): void {
            $table->dropColumn('language');
        });

        Schema::table('groups', function (Blueprint $table): void {
            $table->dropColumn('language');
        });
    }
};
