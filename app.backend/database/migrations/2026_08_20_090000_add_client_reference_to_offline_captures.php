<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency key for records captured offline.
 *
 * A field officer registers a group and its members in an EPA with no signal.
 * Hours later the handset finds a bar of GPRS and POSTs the backlog, retrying
 * anything that does not come back with a response. The dangerous case is the
 * request that *succeeded* and whose response was lost on the way home: without
 * a key, the retry either creates a duplicate group, or 422s on the unique
 * national_id and strands the record on the device forever.
 *
 * So the client stamps every record with a UUID it generates itself and sends
 * it as `client_reference`. A repeat of a reference we already hold is a replay:
 * the original row comes back with 200 instead of 201.
 *
 * Nullable because the web console does not need it — a browser form is a
 * single online submit with a human watching the result.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['groups', 'farmers'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                // Unique, not merely indexed: this constraint is what makes two
                // retries racing each other safe. One insert wins, the other
                // takes a unique violation and is turned back into a replay.
                $table->string('client_reference', 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropUnique($name.'_client_reference_unique');
                $table->dropColumn('client_reference');
            });
        }
    }
};
