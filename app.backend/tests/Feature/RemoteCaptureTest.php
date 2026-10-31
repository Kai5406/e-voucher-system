<?php

use App\Models\RemoteCaptureRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * "Send to PC" (2026-11-01): pair a handset with a PC, send one beneficiary's
 * fingerprint step to it, take the fingers there, collect them on the phone.
 */
beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function rcUser(string $role = 'officer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/** @return array{pc: User, phone: User, station: string, code: string} */
function rcPaired(): array
{
    $pc = rcUser();
    $phone = rcUser();

    $opened = actingAs($pc)->postJson('/api/v1/remote-capture/station', ['label' => 'Desk 1'])->assertCreated();
    $code = $opened->json('data.pair_code');

    actingAs($phone)->postJson('/api/v1/remote-capture/pair', ['code' => $code])
        ->assertOk()
        ->assertJsonPath('data.label', 'Desk 1');

    return ['pc' => $pc, 'phone' => $phone, 'station' => $opened->json('data.id'), 'code' => $code];
}

/** @return array<string, mixed> */
function rcAsk(string $station, array $overrides = []): array
{
    return array_merge([
        'station_id' => $station,
        'client_reference' => 'far-local-1',
        'full_name' => 'Jane Banda',
        'national_id' => 'R5R5GC4S',
        'photo' => base64_encode(str_repeat('j', 2000)),
        'fingers' => ['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'],
    ], $overrides);
}

/** @return list<array<string, mixed>> */
function rcCaptures(): array
{
    return array_map(fn (string $finger, int $i) => [
        'finger' => $finger,
        'template' => base64_encode(str_repeat(chr(97 + $i), 380)),
        'template_format' => 'ISO_19794_2',
        'quality' => 70 + $i,
        'device_serial' => 'H39260503241',
    ], ['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'], [0, 1, 2]);
}

it('opens a station with a six-digit code that lives ten minutes', function () {
    $response = actingAs(rcUser())->postJson('/api/v1/remote-capture/station')->assertCreated();

    expect($response->json('data.pair_code'))->toMatch('/^\d{6}$/');
});

it('refuses a wrong or expired code', function () {
    $pc = rcUser();
    $code = actingAs($pc)->postJson('/api/v1/remote-capture/station')->json('data.pair_code');

    actingAs(rcUser())->postJson('/api/v1/remote-capture/pair', ['code' => $code === '000000' ? '111111' : '000000'])
        ->assertUnprocessable();

    $this->travel(11)->minutes();

    actingAs(rcUser())->postJson('/api/v1/remote-capture/pair', ['code' => $code])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

it('takes requests only from a phone paired with that PC', function () {
    $pc = rcUser();
    $station = actingAs($pc)->postJson('/api/v1/remote-capture/station')->json('data.id');

    actingAs(rcUser())->postJson('/api/v1/remote-capture/requests', rcAsk($station))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('station_id');
});

it('goes round trip: phone asks, PC takes the fingers, phone collects them once', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rcPaired();

    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))
        ->assertCreated()
        ->json('data.id');

    // The PC sees the person, with the photo, to check the face.
    $waiting = actingAs($pc)->getJson("/api/v1/remote-capture/stations/{$station}/waiting")->assertOk();
    expect($waiting->json('data.0.full_name'))->toBe('Jane Banda')
        ->and($waiting->json('data.0.photo'))->not->toBeNull();

    // Before the PC answers, the phone is told to wait.
    actingAs($phone)->getJson("/api/v1/remote-capture/requests/{$id}")
        ->assertJsonPath('data.status', 'PENDING');

    actingAs($pc)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => true,
        'captures' => rcCaptures(),
    ])->assertOk();

    $collected = actingAs($phone)->getJson("/api/v1/remote-capture/requests/{$id}")->assertOk();
    expect($collected->json('data.status'))->toBe('COMPLETED')
        ->and($collected->json('data.captures'))->toHaveCount(3);

    // Once only, and nothing biometric stays on the server.
    actingAs($phone)->getJson("/api/v1/remote-capture/requests/{$id}")
        ->assertJsonPath('data.status', 'COLLECTED')
        ->assertJsonPath('data.captures', []);

    $row = DB::table('remote_capture_requests')->where('id', $id)->first();
    expect($row->templates)->toBeNull()->and($row->photo)->toBeNull();
});

it('keeps templates and photo encrypted while they wait', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rcPaired();
    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');
    actingAs($pc)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => true,
        'captures' => rcCaptures(),
    ])->assertOk();

    $raw = DB::table('remote_capture_requests')->where('id', $id)->value('templates');
    expect($raw)->not->toContain(rcCaptures()[0]['template']);
});

it('will not send fingers back without the face check', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rcPaired();
    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');

    actingAs($pc)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => false,
        'captures' => rcCaptures(),
    ])->assertUnprocessable()->assertJsonValidationErrors('face_confirmed');
});

it('another officer cannot answer or read a station that is not theirs', function () {
    ['phone' => $phone, 'station' => $station] = rcPaired();
    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');
    $stranger = rcUser();

    actingAs($stranger)->getJson("/api/v1/remote-capture/stations/{$station}/waiting")->assertForbidden();
    actingAs($stranger)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => true,
        'captures' => rcCaptures(),
    ])->assertForbidden();
    actingAs($stranger)->getJson("/api/v1/remote-capture/requests/{$id}")->assertForbidden();
});

it('a second press of Send is the same request, not a second one', function () {
    ['phone' => $phone, 'station' => $station] = rcPaired();

    $first = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');
    $second = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');

    expect($second)->toBe($first);
});

it('an unanswered request expires and forgets the photo', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rcPaired();
    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');

    $this->travel(16)->minutes();

    actingAs($pc)->getJson("/api/v1/remote-capture/stations/{$station}/waiting")->assertJsonPath('data', []);
    actingAs($phone)->getJson("/api/v1/remote-capture/requests/{$id}")->assertJsonPath('data.status', 'EXPIRED');
    expect(DB::table('remote_capture_requests')->where('id', $id)->value('photo'))->toBeNull();
});

it('closing the station cancels what was waiting', function () {
    ['pc' => $pc, 'phone' => $phone, 'station' => $station] = rcPaired();
    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station))->json('data.id');

    actingAs($pc)->postJson("/api/v1/remote-capture/stations/{$station}/close")->assertOk();

    expect(RemoteCaptureRequest::query()->find($id)->status)->toBe(RemoteCaptureRequest::CANCELLED);
    actingAs($phone)->postJson('/api/v1/remote-capture/requests', rcAsk($station, ['client_reference' => 'far-2']))
        ->assertUnprocessable();
});

it('a dealer cannot use any of it', function () {
    actingAs(rcUser('dealer'))->postJson('/api/v1/remote-capture/station')->assertForbidden();
    actingAs(rcUser('dealer'))->postJson('/api/v1/remote-capture/pair', ['code' => '123456'])->assertForbidden();
});
