<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ADD — Agricultural Development Division, the tier ABOVE district.
 *
 * PMU's beneficiary template (SAPP_II_Supported_EPAs.xlsx, 2026-10-23) carries
 * an ADD column and requires it in the registration cascade:
 *
 *     ADD -> District -> EPA -> Section -> FO -> Beneficiary
 *
 * Malawi has 8 ADDs; each holds several districts, which is why the FK lives
 * on `districts` and not the other way round. Only four ADDs touch the seven
 * SAPP II agricultural districts, but all eight are seeded so a later
 * programme expansion does not need a migration.
 *
 * Reference data, like the rest of the admin-unit cluster: read-only to the
 * application, owned by the seeder.
 */
return new class extends Migration
{
    /**
     * The eight divisions, with the SAPP II districts each one holds.
     * Mzimba South -> Mzuzu and Balaka -> Machinga are confirmed by the PMU
     * template itself; the other two follow the Ministry's standing map.
     *
     * @var array<string, array{name: string, districts: list<string>}>
     */
    private const DIVISIONS = [
        'KRA' => ['name' => 'Karonga', 'districts' => []],
        'MZU' => ['name' => 'Mzuzu', 'districts' => ['MZN', 'MZS']],
        'KAS' => ['name' => 'Kasungu', 'districts' => ['DAE', 'DAW']],
        'SLM' => ['name' => 'Salima', 'districts' => []],
        'LLW' => ['name' => 'Lilongwe', 'districts' => ['LLE', 'LLW']],
        'MCH' => ['name' => 'Machinga', 'districts' => ['BLK']],
        'BLT' => ['name' => 'Blantyre', 'districts' => []],
        'SHV' => ['name' => 'Shire Valley', 'districts' => []],
    ];

    public function up(): void
    {
        Schema::create('agricultural_development_divisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 8)->unique();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('districts', function (Blueprint $table) {
            // Nullable: a district outside the programme's four divisions has
            // no ADD until someone seeds one, and reference data must never
            // block a migration.
            $table->foreignUuid('add_id')->nullable()->after('region_id')
                ->constrained('agricultural_development_divisions')
                ->cascadeOnUpdate()->nullOnDelete();
        });

        $this->seedDivisions();
    }

    public function down(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('add_id');
        });

        Schema::dropIfExists('agricultural_development_divisions');
    }

    /**
     * Seeded here rather than in AdminUnitsSeeder because that seeder wipes
     * and reloads from the FISP CSVs, which have no ADD column. Keeping the
     * division rows in the migration means `migrate` alone leaves a database
     * the registration cascade can use.
     */
    private function seedDivisions(): void
    {
        $now = now()->toDateTimeString();
        $order = 0;

        foreach (self::DIVISIONS as $code => $division) {
            $id = (string) Str::orderedUuid();

            DB::table('agricultural_development_divisions')->insert([
                'id' => $id,
                'code' => $code,
                'name' => $division['name'],
                'sort_order' => ++$order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($division['districts'] !== []) {
                DB::table('districts')
                    ->whereIn('code', $division['districts'])
                    ->update(['add_id' => $id, 'updated_at' => $now]);
            }
        }
    }
};
