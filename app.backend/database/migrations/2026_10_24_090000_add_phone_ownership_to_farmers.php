<?php

use App\Enums\PhoneOwnership;
use App\Rules\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Say whose phone a beneficiary's number is, and store every number in one
 * spelling.
 *
 * Two changes that belong together. A beneficiary with no handset of their own
 * is now registered against somebody else's number rather than refused, and
 * the record states that — otherwise a voucher SMS looks delivered to the
 * beneficiary when it actually reached a neighbour. See {@see PhoneOwnership}.
 *
 * At the same time every existing number is normalised to E.164. Until now the
 * column held whatever was typed ("0888 123 456", "+265888123456", "265 888
 * 123456"), normalised only at send time, so one handset could be three rows.
 *
 * Numbers that will not normalise are left exactly as they are. They are the
 * real worklist — somebody has to go and ask — and quietly rewriting them
 * would destroy the only evidence of what was captured.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->string('phone_belongs_to', 16)
                ->default(PhoneOwnership::SELF->value)
                ->after('phone');

            // Nullable because SELF needs no name, and required by the request
            // for every other ownership.
            $table->string('phone_owner_name', 120)->nullable()->after('phone_belongs_to');

            // The worklist: a captured number that is not a usable Malawi
            // mobile number. Derived, so it can be recomputed at any time.
            $table->boolean('phone_well_formed')->default(true)->after('phone_owner_name');

            $table->index(['phone_well_formed', 'phone_belongs_to'], 'farmers_phone_quality_index');
        });

        $this->normaliseExistingNumbers();
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndex('farmers_phone_quality_index');
            $table->dropColumn(['phone_belongs_to', 'phone_owner_name', 'phone_well_formed']);
        });
    }

    /**
     * Rewrite what can be rewritten, and flag the rest.
     *
     * Chunked rather than one statement because the normalising rules live in
     * PHP, not in SQL, and there is no second definition of them anywhere —
     * the whole point of {@see PhoneNumber} is that one copy exists.
     */
    private function normaliseExistingNumbers(): void
    {
        DB::table('farmers')
            ->select(['id', 'phone'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $normalised = PhoneNumber::normalise($row->phone);

                    DB::table('farmers')->where('id', $row->id)->update([
                        'phone' => $normalised ?? $row->phone,
                        'phone_well_formed' => $normalised !== null,
                    ]);
                }
            });
    }
};
