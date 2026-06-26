<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Extend audit_events to satisfy the stakeholder spec:
 *  - `outcome` — success / failure. Most rows are success; failed-login etc.
 *    use failure. Indexed because investigators commonly filter failures only.
 *  - `module`  — coarse area of the system (auth, farmers, vouchers,
 *    admin_units, …) derived from the action prefix. Lets us group the feed.
 *  - `session_id` — Sanctum personal-access-token ID for the request that
 *    produced this event. Lets investigators track a session across actions.
 *  - `actor_role` — denormalized at write-time so the audit row stays readable
 *    even if the user's roles change later.
 *
 * Existing rows are back-filled with `outcome = 'success'` (the column default)
 * and `module` derived from the first segment of `action` (e.g. `farmer.*` →
 * `farmers`). The three new nullable columns are safe additions — no
 * down-migration data loss.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->string('outcome', 16)->default('success')->after('action');
            $table->string('module', 32)->nullable()->after('outcome');
            $table->string('session_id', 64)->nullable()->after('actor_id');
            $table->string('actor_role', 32)->nullable()->after('session_id');

            $table->index('outcome');
            $table->index('module');
        });

        // Back-fill module on historic rows so the new filter is useful from
        // day one. Mapping mirrors what the new Auditor emits going forward.
        $map = [
            'farmer' => 'farmers',
            'group' => 'groups',
            'voucher' => 'vouchers',
            'role' => 'roles',
            'auth' => 'auth',
        ];
        foreach ($map as $prefix => $module) {
            DB::table('audit_events')
                ->where('action', 'like', $prefix.'.%')
                ->whereNull('module')
                ->update(['module' => $module]);
        }
    }

    public function down(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->dropIndex(['outcome']);
            $table->dropIndex(['module']);
            $table->dropColumn(['outcome', 'module', 'session_id', 'actor_role']);
        });
    }
};
