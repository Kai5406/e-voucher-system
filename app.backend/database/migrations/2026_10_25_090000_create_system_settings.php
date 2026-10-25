<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings an administrator can change without a deploy.
 *
 * Deliberately small, and deliberately not a replacement for `config/`.
 * Anything that describes the environment — database credentials, the SMS
 * driver, queue connections — stays in config and in `.env`, where it is
 * reviewed and deployed. This table is for the handful of decisions that are
 * *programme policy* rather than plumbing, which the programme may change its
 * mind about on a Tuesday afternoon.
 *
 * Today there is one such decision: which format voucher numbers take. It
 * lives here rather than in config because PMU is still arguing about it, and
 * the answer must be changeable by the people having the argument rather than
 * by whoever can run a deploy.
 *
 * Every write records who made it. A setting that silently changed and nobody
 * owns is worse than no setting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Namespaced by dot, like config keys, so the origin of a setting
            // is readable at a glance: `vouchers.code_format`.
            $table->string('key', 120)->unique();

            // Stored as text and cast by whoever reads it. A typed column per
            // setting would mean a migration for every new one, and the
            // accessors already have to cope with a value this version of the
            // code does not recognise.
            $table->text('value')->nullable();

            // Why it was changed. Optional, but the recalibration path writes
            // one, because "who turned sequential numbers on" is a question
            // somebody will ask months later.
            $table->string('note', 500)->nullable();

            $table->foreignUuid('updated_by_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
