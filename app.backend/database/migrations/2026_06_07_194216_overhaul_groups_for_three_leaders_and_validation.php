<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stakeholder feedback (Phase 2):
 *  - Groups must capture all three office-bearers (chairperson, secretary,
 *    treasurer) — name + national ID + phone + biometric reference each —
 *    not just a single "leader".
 *  - District becomes a FK into the new `districts` reference table so we
 *    carry the official Ministry of Finance vote code consistently.
 *  - Groups gain a manual validation lifecycle (PENDING → VALIDATED) with
 *    audit fields.
 *
 * Backfill: the existing `leader_*` data lands on the chairperson; the
 * free-text `district` is resolved (case-insensitive) against `districts.name`
 * and any unrecognised values are left as NULL for the officer to fix in the
 * UI.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Add the new columns (all nullable so we can backfill in place).
        Schema::table('groups', function (Blueprint $table) {
            $table->string('chairperson_name')->nullable();
            $table->string('chairperson_national_id')->nullable();
            $table->string('chairperson_phone')->nullable();
            $table->string('chairperson_biometric_ref')->nullable();

            $table->string('secretary_name')->nullable();
            $table->string('secretary_national_id')->nullable();
            $table->string('secretary_phone')->nullable();
            $table->string('secretary_biometric_ref')->nullable();

            $table->string('treasurer_name')->nullable();
            $table->string('treasurer_national_id')->nullable();
            $table->string('treasurer_phone')->nullable();
            $table->string('treasurer_biometric_ref')->nullable();

            $table->foreignUuid('district_id')->nullable()->after('group_code')
                ->constrained('districts')->nullOnDelete();

            $table->string('validation_status', 16)->default('PENDING'); // PENDING | VALIDATED
            $table->timestamp('validated_at')->nullable();
            $table->foreignUuid('validated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('validation_note')->nullable();
        });

        // 2. Backfill.
        $districts = DB::table('districts')
            ->select('id', 'name')
            ->get()
            ->keyBy(fn ($d) => strtolower(trim($d->name)));

        DB::table('groups')->orderBy('id')->lazyById(200)->each(function ($row) use ($districts) {
            $districtKey = strtolower(trim((string) ($row->district ?? '')));
            $districtId = $districts->get($districtKey)?->id;

            DB::table('groups')->where('id', $row->id)->update([
                'chairperson_name' => $row->leader_name,
                'chairperson_national_id' => $row->leader_national_id,
                'chairperson_phone' => $row->leader_phone,
                'chairperson_biometric_ref' => $row->leader_thumb_ref,
                'district_id' => $districtId,
            ]);
        });

        // 3. Drop the legacy single-leader + free-text district columns.
        Schema::table('groups', function (Blueprint $table) {
            // The original migration created a composite (district, epa) index;
            // drop it before dropping the column it references.
            try {
                $table->dropIndex(['district', 'epa']);
            } catch (Throwable) {
                // Index name may differ across drivers; ignore if not present.
            }

            $table->dropColumn([
                'leader_name',
                'leader_national_id',
                'leader_phone',
                'leader_thumb_ref',
                'district',
            ]);
        });

        // 4. Add indexes that reflect the new shape.
        Schema::table('groups', function (Blueprint $table) {
            $table->index(['district_id', 'epa']);
            $table->index('validation_status');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            try {
                $table->dropIndex(['district_id', 'epa']);
            } catch (Throwable) {
            }
            try {
                $table->dropIndex(['validation_status']);
            } catch (Throwable) {
            }

            $table->string('district')->nullable();
            $table->string('leader_name')->nullable();
            $table->string('leader_national_id')->nullable();
            $table->string('leader_phone')->nullable();
            $table->string('leader_thumb_ref')->nullable();
        });

        DB::table('groups')->orderBy('id')->lazyById(200)->each(function ($row) {
            $district = $row->district_id
                ? DB::table('districts')->where('id', $row->district_id)->value('name')
                : null;

            DB::table('groups')->where('id', $row->id)->update([
                'leader_name' => $row->chairperson_name,
                'leader_national_id' => $row->chairperson_national_id,
                'leader_phone' => $row->chairperson_phone,
                'leader_thumb_ref' => $row->chairperson_biometric_ref,
                'district' => $district,
            ]);
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('district_id');
            $table->dropConstrainedForeignId('validated_by_id');
            $table->dropColumn([
                'chairperson_name', 'chairperson_national_id', 'chairperson_phone', 'chairperson_biometric_ref',
                'secretary_name', 'secretary_national_id', 'secretary_phone', 'secretary_biometric_ref',
                'treasurer_name', 'treasurer_national_id', 'treasurer_phone', 'treasurer_biometric_ref',
                'validation_status', 'validated_at', 'validation_note',
            ]);
            $table->index(['district', 'epa']);
        });
    }
};
