<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a beneficiary's fingerprints live.
 *
 * `farmers.thumb_ref` and `farmers.biometric_ref` already existed, but each is
 * a single free-text string and neither has ever held anything a matcher could
 * use. They are left alone — something may still be referring to them — and
 * this table is the real store.
 *
 * A table rather than columns on `farmers`, for three reasons that all turn
 * out to matter at a redemption counter:
 *
 *  1. A beneficiary needs more than one finger on file. Fingertips worn flat
 *     by hoe handles are ordinary here, and a single stored thumb that will
 *     not read again means a person who cannot collect their fertiliser.
 *  2. A template is only meaningful with its finger position and its format.
 *     Comparing a right thumb against a stored left thumb does not error, it
 *     just fails — which looks exactly like the wrong person.
 *  3. Which scanner took the capture has to be recorded. When one unit turns
 *     out to be faulty, the question "whose enrolments do we redo" must be
 *     answerable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farmer_fingerprints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained('farmers')->cascadeOnDelete();

            // See App\Enums\FingerPosition and App\Enums\TemplateFormat.
            $table->string('finger', 16);
            $table->string('template_format', 16);

            // Base64 of the vendor template, not an image. Text rather than a
            // binary column so the same schema works on PostgreSQL and on the
            // SQLite the tests run against; a minutiae record is a few hundred
            // bytes, so the encoding overhead is irrelevant.
            //
            // NO FINGERPRINT IMAGE IS EVER STORED. A template cannot be turned
            // back into a picture of somebody's finger, and an image can.
            $table->text('template');

            // 0–100 as the SDK reported it. Kept because a low-quality capture
            // that was accepted anyway is the thing to re-take on a follow-up
            // visit, rather than discovering it at the counter.
            $table->unsignedTinyInteger('quality')->nullable();

            // Which unit took it. A faulty scanner is a batch of enrolments to
            // redo, and without this there is no way to find them.
            $table->string('device_model', 40)->nullable();
            $table->string('device_serial', 64)->nullable();

            $table->timestamp('captured_at');
            $table->foreignUuid('captured_by_id')->nullable()->constrained('users')->nullOnDelete();

            // Offline capture replay key, exactly as the farmer and group
            // tables use one: a handset that retries a push must not enrol the
            // same finger twice.
            $table->string('client_reference', 64)->nullable()->unique();

            $table->timestamps();

            // One current template per finger per beneficiary. A re-capture
            // replaces rather than accumulates, so "what is this person's
            // right thumb" has exactly one answer at the counter. The audit
            // trail keeps the fact that it was replaced and by whom; keeping
            // every superseded template instead would mean a matcher had to
            // choose between them, which is a decision no counter should make.
            $table->unique(['farmer_id', 'finger'], 'farmer_fingerprints_finger_unique');

            $table->index('captured_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farmer_fingerprints');
    }
};
