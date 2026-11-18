<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Offices (tenants) in one database.
 *
 * Every row that exists today belongs to the founding office, IFAD. Each
 * office table gets `tenant_id`, filled with IFAD for the rows already there.
 * On Postgres a column with a fixed default is added without rewriting the
 * table, so the live data is not copied or moved. The default is then
 * dropped, so a row written later without an office fails loudly instead of
 * landing in IFAD by accident.
 *
 * The rules that said "unique in the whole system" become "unique in the
 * office": one person can be a farmer in IFAD and in ILSA.
 */
return new class extends Migration
{
    private const FOUNDING_ID = '01936b2e-0000-7000-8000-000000000001';

    /** A copy of Tenancy::TABLES as it was when this ran. */
    private const TABLES = [
        'groups', 'farmers', 'seasons', 'packages', 'package_items', 'vouchers',
        'agro_dealers', 'redemptions', 'audit_events', 'sms_logs',
        'message_templates', 'outbox_messages', 'import_batches',
        'import_batch_errors', 'beneficiary_roster', 'farmer_fingerprints',
        'system_settings', 'voucher_recalibrations', 'voucher_code_history',
        'verification_tickets', 'voucher_sheet_prints', 'remote_capture_stations',
        'remote_capture_pairings', 'remote_capture_requests', 'voucher_pins',
        'recapture_permits', 'farmer_revisions',
    ];

    /** Sign-in rows can have no office. */
    private const NULLABLE = ['audit_events', 'sms_logs', 'outbox_messages'];

    /**
     * Unique in the system before, unique in the office now.
     *
     * @var array<string, list<array{0: string, 1: list<string>}>>
     */
    private const UNIQUES = [
        'groups' => [['groups_group_code_unique', ['group_code']]],
        'farmers' => [
            ['farmers_farmer_code_unique', ['farmer_code']],
            ['farmers_national_id_unique', ['national_id']],
        ],
        'seasons' => [['seasons_name_unique', ['name']]],
        'vouchers' => [['vouchers_voucher_code_unique', ['voucher_code']]],
        'agro_dealers' => [['agro_dealers_shop_code_unique', ['shop_code']]],
        'message_templates' => [['message_templates_code_language_unique', ['code', 'language']]],
        'beneficiary_roster' => [
            ['roster_source_row_unique', ['source_file', 'source_sheet', 'source_row']],
            ['beneficiary_roster_voucher_code_unique', ['voucher_code']],
        ],
        'system_settings' => [['system_settings_key_unique', ['key']]],
        'voucher_code_history' => [['voucher_code_history_code_unique', ['code']]],
        'voucher_sheet_prints' => [['voucher_sheet_prints_fo_code_reprint_number_unique', ['fo_code', 'reprint_number']]],
    ];

    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->json('brand')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('tenants')->insert([
            'id' => self::FOUNDING_ID,
            'code' => 'ifad',
            'name' => 'IFAD',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('tenant_user', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['tenant_id', 'user_id']);
            $table->index('user_id');
        });

        // Everyone who can sign in today works for the founding office.
        DB::statement(
            'INSERT INTO tenant_user (tenant_id, user_id, created_at, updated_at) '
            .'SELECT ?, id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM users',
            [self::FOUNDING_ID],
        );

        // The office a sign-in works in. Empty on tokens from before offices.
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->uuid('tenant_id')->nullable()->index();
        });

        $pgsql = DB::getDriverName() === 'pgsql';

        foreach (self::TABLES as $name) {
            $nullable = in_array($name, self::NULLABLE, true);

            if ($pgsql) {
                // The link is named the way Laravel names it, so down() and
                // any later migration can drop it by the usual name.
                DB::statement(sprintf(
                    'ALTER TABLE %1$s ADD COLUMN tenant_id uuid %2$s DEFAULT %3$s '
                    .'CONSTRAINT %1$s_tenant_id_foreign REFERENCES tenants(id) ON DELETE RESTRICT',
                    $name,
                    $nullable ? 'NULL' : 'NOT NULL',
                    DB::getPdo()->quote(self::FOUNDING_ID),
                ));
                DB::statement(sprintf('ALTER TABLE %s ALTER COLUMN tenant_id DROP DEFAULT', $name));
                DB::statement(sprintf('CREATE INDEX %1$s_tenant_id_index ON %1$s (tenant_id)', $name));
            } else {
                // SQLite (the tests) cannot add a linked column with a value;
                // the column and its filter are what the tests need.
                Schema::table($name, function (Blueprint $table) use ($nullable): void {
                    $column = $table->uuid('tenant_id');
                    $nullable ? $column->nullable() : $column->default(self::FOUNDING_ID);
                    $table->index('tenant_id');
                });
            }
        }

        foreach (self::UNIQUES as $name => $indexes) {
            foreach ($indexes as [$old, $columns]) {
                Schema::table($name, function (Blueprint $table) use ($old, $columns, $name): void {
                    $table->dropUnique($old);
                    $table->unique(['tenant_id', ...$columns], $name.'_tenant_'.implode('_', $columns).'_unique');
                });
            }
        }
    }

    public function down(): void
    {
        // A second office's rows cannot fit back under "unique in the whole
        // system", and dropping the column would merge them into IFAD's.
        if (DB::table('tenants')->where('id', '!=', self::FOUNDING_ID)->exists()) {
            throw new RuntimeException('Another office exists. Undoing offices would mix its data into IFAD; remove that office first.');
        }

        foreach (self::UNIQUES as $name => $indexes) {
            foreach ($indexes as [$old, $columns]) {
                Schema::table($name, function (Blueprint $table) use ($old, $columns, $name): void {
                    $table->dropUnique($name.'_tenant_'.implode('_', $columns).'_unique');
                    $table->unique($columns, $old);
                });
            }
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                if (DB::getDriverName() === 'pgsql') {
                    $table->dropForeign(['tenant_id']);
                }
                $table->dropIndex($name.'_tenant_id_index');
                $table->dropColumn('tenant_id');
            });
        }

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        Schema::dropIfExists('tenant_user');
        Schema::dropIfExists('tenants');
    }
};
