<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A third way to pass the second factor: an authenticator app.
 *
 * SMS and email both depend on something the ministry has to pay for and
 * configure, and on a network reaching the person. An authenticator app needs
 * neither — the code is computed on the phone from a shared secret and the
 * clock. For a console user in an office with no SMTP relay and no SMS
 * credit, it is the only second factor that actually works.
 *
 * `totp_secret` is the shared secret. It has to be reversible — the phone and
 * the server must derive the same code — so it is encrypted at rest rather
 * than hashed. That protects a leaked database dump and nothing more; anybody
 * holding both the dump and APP_KEY can mint codes, exactly as they could
 * already mint sessions.
 *
 * `totp_last_used_step` is the replay guard and is the reason this is not
 * three columns. A TOTP code is valid for a whole 30-second step, so without
 * recording the step that was spent, a code read over somebody's shoulder —
 * or lifted from a phishing page — can be used a second time inside the same
 * window. Storing the step number makes each code single-use.
 *
 * `totp_recovery_codes` is the way back in when the phone is lost, which on
 * this programme means a handset stolen at a market or dropped in a field.
 * Without them, losing the phone means an administrator has to reset the
 * account by hand, and the only administrator may be the person locked out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('totp_secret')->nullable()->after('password');

            // Enrolment is not complete until the user has proved the app is
            // working by typing one code from it. An unconfirmed secret must
            // never be accepted at sign-in, or a half-finished setup locks
            // the account.
            $table->timestamp('totp_confirmed_at')->nullable()->after('totp_secret');

            $table->unsignedBigInteger('totp_last_used_step')->nullable()->after('totp_confirmed_at');

            $table->text('totp_recovery_codes')->nullable()->after('totp_last_used_step');
        });

        Schema::table('login_challenges', function (Blueprint $table) {
            // An authenticator challenge sends nothing and has nothing to
            // send it to: the code already exists on the user's phone. Both
            // columns were NOT NULL because until now every channel
            // delivered a code somewhere.
            $table->string('destination', 191)->nullable()->change();
            $table->string('code_hash')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'totp_secret',
                'totp_confirmed_at',
                'totp_last_used_step',
                'totp_recovery_codes',
            ]);
        });

        // Deliberately not reverting the two columns to NOT NULL. Any
        // authenticator challenge already in the table has nulls in them, and
        // a down migration that fails halfway is worse than one that leaves a
        // column more permissive than it found it.
    }
};
