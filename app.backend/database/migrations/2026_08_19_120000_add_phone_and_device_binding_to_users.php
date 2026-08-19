<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Device binding + a phone number for second-factor delivery.
 *
 * `device_id` is a UUID the mobile app generates for itself on first run and
 * keeps in its own storage — deliberately NOT a hardware identifier. Cloned
 * handsets ship with duplicate MAC addresses, so binding to hardware binds two
 * different clerks to the same identity; an app-generated value cannot collide.
 *
 * Unique because one device belongs to one clerk: that is the whole control.
 * If a second account presents a device that is already bound, it is a shared
 * or stolen handset and login is refused rather than silently re-pointed.
 *
 * `phone` carries the OTP for app logins. It is separate from any dealer or
 * farmer phone: this is the number that authenticates the *user account*.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('device_id', 64)->nullable()->unique()->after('user_type');
            $table->timestamp('device_bound_at')->nullable()->after('device_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['device_id']);
            $table->dropColumn(['phone', 'device_id', 'device_bound_at']);
        });
    }
};
