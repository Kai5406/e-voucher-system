<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Introduce an explicit `user_type` axis on users — independent of roles &
 * permissions, but always paired with them. user_type answers "what kind
 * of person is this account for?" (internal staff, dealer, …), while
 * roles still control what they can do.
 *
 * This stops the dealer-link picker from surfacing internal admins just
 * because Gate::before grants them every ability, and gives us a stable
 * anchor for dealer-only landing pages and audit segmentation.
 *
 * Back-fill rule for existing rows:
 *  - users linked to an AgroDealer row (the structural definition of a
 *    dealer) → DEALER
 *  - users with the `dealer` role but not linked yet → DEALER
 *  - everyone else → INTERNAL
 *
 * The set of allowed values (INTERNAL / DEALER / FARMER / EXTERNAL)
 * lives in the User model as constants — no DB-level CHECK so adding a
 * new type later doesn't need a migration. Validation lives at the
 * request layer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('user_type', 32)->default('INTERNAL')->after('email')->index();
        });

        // Pass 1: anyone structurally a dealer (linked AgroDealer row).
        $dealerUserIds = DB::table('agro_dealers')
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        if (! empty($dealerUserIds)) {
            DB::table('users')
                ->whereIn('id', $dealerUserIds)
                ->update(['user_type' => 'DEALER']);
        }

        // Pass 2: anyone holding the `dealer` role but not linked yet.
        $roleDealerIds = DB::table('users')
            ->join('model_has_roles', function ($join) {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', '=', User::class);
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'dealer')
            ->pluck('users.id')
            ->all();

        if (! empty($roleDealerIds)) {
            DB::table('users')
                ->whereIn('id', $roleDealerIds)
                ->update(['user_type' => 'DEALER']);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['user_type']);
            $table->dropColumn('user_type');
        });
    }
};
