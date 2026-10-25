<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two tables that make renumbering survivable.
 *
 * ## Why a retired code must stay resolvable
 *
 * The moment a voucher number is issued it starts escaping. It goes onto a
 * printed sheet, into an SMS, into a notebook at a dealer's counter, onto a
 * scrap of paper in somebody's pocket. Changing the number in the database
 * does not reach any of those.
 *
 * So a beneficiary will walk up to a counter holding a number the system no
 * longer recognises, and the only acceptable answer is to serve them. Any
 * other answer means a renumbering decision taken in an office becomes a
 * person sent home empty-handed.
 *
 * `voucher_code_history` keeps every code a voucher has ever had. Lookup
 * checks the current code first, then here. A retired code resolves to its
 * voucher for ever.
 *
 * ## Why the run is its own table
 *
 * `voucher_recalibrations` records each renumbering as an event with a plan, a
 * result and a person attached. Without it, a thousand changed codes are a
 * thousand unexplained edits; with it they are one decision somebody owns, and
 * the report can say which farmer organisations now hold wrong sheets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_recalibrations', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // DRY_RUN rows are kept, not thrown away. The plan somebody
            // reviewed is the evidence for the change they then approved, and
            // a dry run that found a problem is worth keeping even when
            // nothing was applied.
            $table->string('mode', 10);          // DRY_RUN | APPLIED
            $table->string('from_format', 20)->nullable();
            $table->string('to_format', 20);

            // Null means every FO. A code rather than an id because the roster
            // carries PMU's FO code verbatim and may name an FO we have no
            // group row for yet.
            $table->string('scope_fo_code', 40)->nullable();

            $table->unsignedInteger('vouchers_examined')->default(0);
            $table->unsignedInteger('vouchers_renumbered')->default(0);
            $table->unsignedInteger('roster_lines_numbered')->default(0);

            // Beneficiaries whose number changed after it had already been
            // sent or printed. The actionable part of the report: these are
            // the people who must be told, and the sheets that must be
            // reprinted.
            $table->unsignedInteger('reprints_needed')->default(0);

            // Anything the run refused to do and why, as a list. A run that
            // half-succeeded must say what it skipped; silence would leave
            // somebody holding a number that was never reissued.
            $table->json('problems')->nullable();

            $table->string('note', 500)->nullable();

            $table->foreignUuid('performed_by_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['mode', 'created_at']);
        });

        Schema::create('voucher_code_history', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();

            // Unique across the table AND distinct from every live
            // `vouchers.voucher_code`, which the service enforces: a retired
            // code that collides with a live one would resolve two vouchers,
            // and a counter would have no way to tell which.
            $table->string('code', 40)->unique();

            $table->string('format', 20)->nullable();

            // Whether this code ever left the building. If it did, the
            // beneficiary needs telling; if it did not, the change is
            // invisible to them and costs nothing. Set from the voucher's own
            // notification and print history at the time of the change.
            $table->boolean('was_communicated')->default(false);

            $table->timestamp('retired_at');

            $table->foreignUuid('recalibration_id')->nullable()
                ->constrained('voucher_recalibrations')->nullOnDelete();

            $table->foreignUuid('retired_by_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('voucher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_code_history');
        Schema::dropIfExists('voucher_recalibrations');
    }
};
