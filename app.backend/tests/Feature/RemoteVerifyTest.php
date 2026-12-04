<?php

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\RemoteCaptureRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\VerificationTicket;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * "Send to PC" at the counter (2026-11-25): a dealer's phone whose scanner
 * has failed asks a paired PC to check the person collecting. The PC's check
 * earns a ticket, and the ticket passes to the phone user along the pairing.
 */
beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function rvUser(string $role = 'dealer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function rvFarmer(string $nationalId = 'PDK119AW'): Farmer
{
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Counter Test Club',
        'type' => 'CLUB',
    ]));

    $farmer = (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Lemson Ziwa',
        'national_id' => $nationalId,
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 45,
        'household_size' => 4,
    ]);

    FarmerFingerprint::create([
        'farmer_id' => $farmer->getKey(),
        'finger' => FingerPosition::RIGHT_THUMB,
        'template_format' => TemplateFormat::ISO_19794_2,
        'template' => base64_encode(str_repeat('a', 150)),
        'quality' => 86,
        'captured_at' => now(),
    ]);

    return $farmer;
}

/** @return array{pc: User, phone: User, station: string} */
function rvPaired(): array
{
    $pc = rvUser();
    $phone = rvUser();

    $opened = actingAs($pc)->postJson('/api/v1/remote-verify/station', ['label' => 'Shop PC'])->assertCreated();
    actingAs($phone)->postJson('/api/v1/remote-verify/pair', ['code' => $opened->json('data.pair_code')])
        ->assertOk()
        ->assertJsonPath('data.label', 'Shop PC');

    return ['pc' => $pc, 'phone' => $phone, 'station' => $opened->json('data.id')];
}

function rvAsk(User $phone, string $station, Farmer $farmer, string $ref = 'hand-over-1'): string
{
    return actingAs($phone)->postJson('/api/v1/remote-verify/requests', [
        'station_id' => $station,
        'client_reference' => $ref,
        'farmer_id' => $farmer->getKey(),
        'voucher_code' => 'BLK019-0045/1',
    ])->assertCreated()->json('data.id');
}

/** The PC fetches the templates the way the portal does, earning a ticket. */
function rvTicketFor(User $pc, Farmer $farmer): string
{
    return actingAs($pc)->postJson('/api/v1/verify/identity', ['farmer_id' => $farmer->getKey()])
        ->assertOk()
        ->json('meta.verification_ticket');
}

it('goes round trip: phone asks, PC checks, the ticket passes to the phone once', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();
    $id = rvAsk($phone, $station, $farmer);

    $waiting = actingAs($pc)->getJson("/api/v1/remote-verify/stations/{$station}/waiting")->assertOk();
    expect($waiting->json('data.0.full_name'))->toBe('Lemson Ziwa')
        ->and($waiting->json('data.0.national_id_tail'))->toBe('19AW')
        ->and($waiting->json('data.0.voucher_code'))->toBe('BLK019-0045/1');

    actingAs($phone)->getJson("/api/v1/remote-verify/requests/{$id}")
        ->assertOk()->assertJsonPath('data.status', 'PENDING');

    $ticket = rvTicketFor($pc, $farmer);
    actingAs($pc)->postJson("/api/v1/remote-verify/requests/{$id}/complete", [
        'verification_ticket_id' => $ticket,
        'verification_score' => 160,
        'verification_finger' => 'RIGHT_THUMB',
    ])->assertOk();

    expect(VerificationTicket::query()->find($ticket)->issued_to_id)->toBe($phone->getKey());

    actingAs($phone)->getJson("/api/v1/remote-verify/requests/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'COMPLETED')
        ->assertJsonPath('data.verification.ticket_id', $ticket)
        ->assertJsonPath('data.verification.score', 160)
        ->assertJsonPath('data.verification.finger', 'RIGHT_THUMB');

    // Once only.
    actingAs($phone)->getJson("/api/v1/remote-verify/requests/{$id}")
        ->assertOk()->assertJsonPath('data.status', 'COLLECTED');
});

it('refuses a ticket earned for somebody else', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();
    $other = rvFarmer('QWM3G3E9');
    $id = rvAsk($phone, $station, $farmer);

    actingAs($pc)->postJson("/api/v1/remote-verify/requests/{$id}/complete", [
        'verification_ticket_id' => rvTicketFor($pc, $other),
        'verification_score' => 160,
        'verification_finger' => 'RIGHT_THUMB',
    ])->assertUnprocessable()->assertJsonValidationErrors('verification_ticket_id');
});

it('refuses a ticket the PC user did not earn', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();
    $id = rvAsk($phone, $station, $farmer);
    // Earned first: fetching it signs in as the stranger.
    $strangers = rvTicketFor(rvUser(), $farmer);

    actingAs($pc)->postJson("/api/v1/remote-verify/requests/{$id}/complete", [
        'verification_ticket_id' => $strangers,
        'verification_score' => 160,
        'verification_finger' => 'RIGHT_THUMB',
    ])->assertUnprocessable()->assertJsonValidationErrors('verification_ticket_id');
});

it('takes requests only from a phone paired with that PC', function () {
    ['station' => $station] = rvPaired();
    $stranger = rvUser();

    actingAs($stranger)->postJson('/api/v1/remote-verify/requests', [
        'station_id' => $station,
        'client_reference' => 'x',
        'farmer_id' => rvFarmer()->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('station_id');
});

it('another user cannot answer a station that is not theirs', function () {
    ['phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();
    $id = rvAsk($phone, $station, $farmer);
    $other = rvUser();

    actingAs($other)->getJson("/api/v1/remote-verify/stations/{$station}/waiting")->assertForbidden();
    actingAs($other)->postJson("/api/v1/remote-verify/requests/{$id}/complete", [
        'verification_ticket_id' => rvTicketFor($other, $farmer),
        'verification_score' => 160,
        'verification_finger' => 'RIGHT_THUMB',
    ])->assertForbidden();
});

it('a second press of Send is the same request', function () {
    ['phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();

    expect(rvAsk($phone, $station, $farmer))->toBe(rvAsk($phone, $station, $farmer));
});

it('keeps the field desk and the dealer desk apart', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rvPaired();
    $id = rvAsk($phone, $station, rvFarmer());

    // The field desk's waiting list does not show a check, and the field
    // desk's complete cannot answer one.
    $pc->givePermissionTo('farmers.enrol_biometrics');
    actingAs($pc)->getJson("/api/v1/remote-capture/stations/{$station}/waiting")
        ->assertOk()->assertJsonCount(0, 'data');
    actingAs($pc)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => true,
        'captures' => [[
            'finger' => 'RIGHT_THUMB',
            'template' => base64_encode(str_repeat('a', 150)),
            'template_format' => 'ISO_19794_2',
        ]],
    ])->assertUnprocessable();

    expect(RemoteCaptureRequest::query()->find($id)->status)->toBe('PENDING');
});

it('an officer without the counter grant cannot use it', function () {
    actingAs(rvUser('mne'))->postJson('/api/v1/remote-verify/station')->assertForbidden();
});

it('the passed ticket pays out a hand-over from the phone', function () {
    // The end of the chain: the redemption checks the ticket was issued to
    // the user posting it. After the hand-over it is the phone user.
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();
    $id = rvAsk($phone, $station, $farmer);
    $ticket = rvTicketFor($pc, $farmer);

    actingAs($pc)->postJson("/api/v1/remote-verify/requests/{$id}/complete", [
        'verification_ticket_id' => $ticket,
        'verification_score' => 160,
        'verification_finger' => 'RIGHT_THUMB',
    ])->assertOk();

    $record = VerificationTicket::query()->find($ticket);
    expect($record->issued_to_id)->toBe($phone->getKey())
        ->and($record->isLive())->toBeTrue();
});

it('has room for every finger name in the PC answer', function () {
    // SQLite ignores varchar widths, which is how an 8-character column took
    // RIGHT_THUMB in every test here and refused LEFT_THUMB with a 500 on the
    // live Postgres. So the width is read from the database that enforces it.
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Only Postgres enforces varchar widths.');
    }

    $width = (int) DB::scalar(
        "select character_maximum_length from information_schema.columns
         where table_name = 'remote_capture_requests' and column_name = 'verification_finger'"
    );

    $longest = collect(FingerPosition::cases())->max(fn (FingerPosition $finger) => strlen($finger->value));

    expect($width)->toBeGreaterThanOrEqual($longest);
});

it('saves a PC answer for the longest finger name', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rvPaired();
    $farmer = rvFarmer();
    $id = rvAsk($phone, $station, $farmer);
    $ticket = rvTicketFor($pc, $farmer);

    $longest = collect(FingerPosition::cases())
        ->sortByDesc(fn (FingerPosition $finger) => strlen($finger->value))
        ->first();

    actingAs($pc)->postJson("/api/v1/remote-verify/requests/{$id}/complete", [
        'verification_ticket_id' => $ticket,
        'verification_score' => 143,
        'verification_finger' => $longest->value,
    ])->assertOk();

    expect(RemoteCaptureRequest::query()->find($id)->verification_finger)->toBe($longest->value);
});
