<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per printed sheet of voucher numbers.
 *
 * ## Why a table and not just an audit row
 *
 * The sheet exists because decision makers want numbers pre-generated and the
 * programme expects never to get an SMS gateway. So a paper list of every
 * voucher number in a farmer organisation has to leave the building, and under
 * the SEQUENTIAL format that list is a column of guessable codes — `MZS014-0001`
 * tells the reader that `MZS014-0002` exists. The second factor at the counter
 * is what keeps that safe (see `documentation/redemption-verification.md`), but
 * a leaked sheet is still a map of the whole FO.
 *
 * An audit row would record who printed and when. It would not help with the
 * question actually asked when a sheet turns up where it should not be: **which
 * print is this?** So each print gets a row here and a short reference drawn
 * from its id, and that reference is printed on every page of the paper. A
 * recovered sheet names its own print record, which names the user, the minute,
 * and the address they printed from.
 *
 * The reprint counter is on the paper for the same reason. Two sheets carrying
 * the same numbers and different references are a reprint, which is ordinary;
 * five of them are a question worth asking.
 *
 * ## What a row here is not
 *
 * It is not proof the sheet was handed to anybody, and not proof it was ever
 * physically printed — the PDF may have been streamed and closed. It records
 * that the server produced the document. The row is written **before** the PDF
 * renders, deliberately: a print record with no sheet is a harmless surplus,
 * while a sheet with no print record is the thing this table exists to prevent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_sheet_prints', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // The scope of the sheet. Denormalised from the roster rather than
            // keyed, because an FO code is a string in PMU's file and not a
            // table of ours; the name and district are kept so a print record
            // stays readable after a later import changes the spelling.
            $table->string('fo_code', 40)->index();
            $table->string('fo_name')->nullable();
            $table->string('district_name')->nullable();

            // What was on the page, as it was at print time. These are the
            // numbers that would need chasing if this print leaked, so they are
            // frozen here rather than recomputed from the roster later.
            $table->unsignedInteger('lines_total')->default(0);
            $table->unsignedInteger('lines_numbered')->default(0);
            $table->unsignedInteger('lines_unnumbered')->default(0);
            $table->string('first_code', 40)->nullable();
            $table->string('last_code', 40)->nullable();

            // The code format in force, and the verification policy in force.
            // Both are copied onto the row for the same reason a redemption
            // copies its policy: the rule may be tightened afterwards, and a
            // print made under the old rule must not read as a breach of the
            // new one.
            $table->string('code_format', 20);
            $table->string('verification_policy', 30)->nullable();

            // 1 for the first sheet of this FO, 2 for the next, and so on.
            // Printed on the paper.
            $table->unsignedInteger('reprint_number')->default(1);

            $table->foreignUuid('printed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('printed_ip', 45)->nullable();
            $table->timestamp('printed_at');

            // Optional, and asked for in the console. "Chairperson lost the
            // first copy" is the sentence that makes a fifth reprint readable.
            $table->string('note', 500)->nullable();

            $table->timestamps();

            // "How many times has this FO been printed, and when last" is the
            // only question asked of this table at speed.
            $table->index(['fo_code', 'printed_at']);

            // Two sheets of the same FO both calling themselves "Print 1" is
            // the one thing the reprint counter must not do, so the database
            // says so rather than a lock in one service method. The first
            // attempt at this was `lockForUpdate()->count()`, which Postgres
            // rejects outright - FOR UPDATE is not allowed with an aggregate -
            // and which would in any case have locked nothing on the very
            // first print, when there are no rows to lock.
            $table->unique(['fo_code', 'reprint_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_sheet_prints');
    }
};
