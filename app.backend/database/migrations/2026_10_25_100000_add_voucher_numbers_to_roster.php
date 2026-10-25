<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-generated voucher numbers on the roster line.
 *
 * The roster is PMU's list of who is supposed to be on the programme. Putting
 * the number here, rather than on the voucher, is what makes a printed sheet
 * possible: the sheet can be produced and handed to a farmer organisation
 * before a single person has been enrolled, which is the whole requirement.
 *
 * **A number on a roster line grants nothing.** It is a label waiting for a
 * person. The line still has to be married to an enrolled beneficiary, and
 * that beneficiary still has to be validated, before any voucher exists. A
 * sheet of numbers is not a sheet of entitlements, and the printed sheet says
 * so on its face.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiary_roster', function (Blueprint $table) {
            // Unique across the whole table, not just within an FO. Two
            // identical numbers anywhere is the failure mode that ends with
            // one person collecting another's fertiliser, so the database
            // refuses it rather than trusting the generator.
            $table->string('voucher_code', 40)->nullable()->unique();

            // Which format produced it. Recorded because a recalibration needs
            // to know what it is replacing, and because a column of codes with
            // no stated format is a dataset nobody can reason about later.
            $table->string('voucher_code_format', 20)->nullable();

            // The position within the FO. Kept as a number as well as inside
            // the code so a gap or a duplicate can be found with a query
            // rather than by parsing strings.
            $table->unsignedInteger('voucher_code_sequence')->nullable();

            $table->timestamp('voucher_code_generated_at')->nullable();

            // Which generation run produced it. The link that lets a
            // recalibration report say exactly which sheets are now wrong and
            // therefore which farmer organisations need a reprint.
            $table->uuid('voucher_code_run_id')->nullable();

            // The FO plus its sequence, which is how the generator finds the
            // next free position and how a reprint query selects one FO's
            // lines in order.
            $table->index(
                ['source_fo_code', 'voucher_code_sequence'],
                'roster_fo_sequence_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('beneficiary_roster', function (Blueprint $table) {
            $table->dropIndex('roster_fo_sequence_index');
            $table->dropUnique(['voucher_code']);
            $table->dropColumn([
                'voucher_code',
                'voucher_code_format',
                'voucher_code_sequence',
                'voucher_code_generated_at',
                'voucher_code_run_id',
            ]);
        });
    }
};
