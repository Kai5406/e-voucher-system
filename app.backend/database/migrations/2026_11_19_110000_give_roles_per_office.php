<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles per office (Spatie "teams", keyed by `tenant_id`).
 *
 * Each office has its own roles: ILSA's "officer" can be given different
 * permissions from IFAD's, and an admin in one office is nobody in the other.
 * Every role and every role given to a person today belongs to IFAD.
 *
 * A fresh install made the columns in the permission tables' own migration,
 * because teams were on when it ran; then only the IFAD labels are needed.
 */
return new class extends Migration
{
    private const FOUNDING_ID = '01936b2e-0000-7000-8000-000000000001';

    public function up(): void
    {
        if (! Schema::hasColumn('roles', 'tenant_id')) {
            Schema::table('roles', function (Blueprint $table): void {
                $table->uuid('tenant_id')->nullable();
                $table->index('tenant_id', 'roles_team_foreign_key_index');
            });
            Schema::table('roles', function (Blueprint $table): void {
                $table->dropUnique('roles_name_guard_name_unique');
                $table->unique(['tenant_id', 'name', 'guard_name']);
            });
        }

        foreach (['model_has_roles' => 'role_id', 'model_has_permissions' => 'permission_id'] as $pivot => $key) {
            if (Schema::hasColumn($pivot, 'tenant_id')) {
                continue;
            }

            $primary = $pivot === 'model_has_roles'
                ? 'model_has_roles_role_model_type_primary'
                : 'model_has_permissions_permission_model_type_primary';

            Schema::table($pivot, function (Blueprint $table) use ($pivot): void {
                $table->uuid('tenant_id')->default(self::FOUNDING_ID);
                $table->index('tenant_id', $pivot.'_team_foreign_key_index');
            });

            Schema::table($pivot, function (Blueprint $table) use ($primary, $key): void {
                $table->dropPrimary($primary);
                $table->primary(['tenant_id', $key, 'model_id', 'model_type'], $primary);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE {$pivot} ALTER COLUMN tenant_id DROP DEFAULT");
            }
        }

        DB::table('roles')->whereNull('tenant_id')->update(['tenant_id' => self::FOUNDING_ID]);

        app('cache')->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        foreach (['model_has_roles' => 'role_id', 'model_has_permissions' => 'permission_id'] as $pivot => $key) {
            $primary = $pivot === 'model_has_roles'
                ? 'model_has_roles_role_model_type_primary'
                : 'model_has_permissions_permission_model_type_primary';

            // Only the founding office's rows fit the old shape.
            DB::table($pivot)->where('tenant_id', '!=', self::FOUNDING_ID)->delete();

            Schema::table($pivot, function (Blueprint $table) use ($primary, $key, $pivot): void {
                $table->dropPrimary($primary);
                $table->dropIndex($pivot.'_team_foreign_key_index');
                $table->dropColumn('tenant_id');
                $table->primary([$key, 'model_id', 'model_type'], $primary);
            });
        }

        DB::table('roles')->where('tenant_id', '!=', self::FOUNDING_ID)->delete();

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'name', 'guard_name']);
            $table->dropIndex('roles_team_foreign_key_index');
            $table->dropColumn('tenant_id');
            $table->unique(['name', 'guard_name']);
        });

        app('cache')->forget(config('permission.cache.key'));
    }
};
