<?php

use App\Enums\FingerPosition;
use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use App\Enums\TemplateFormat;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\FarmerRevision;
use App\Models\RecapturePermit;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\User;
use App\Services\FarmerPhotoService;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

/**
 * Controlled recapture (2026-11-18): the office allows parts of a verified
 * record to be redone, the phone redoes them on the same farmer, and every
 * change is kept.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    Storage::fake(FarmerPhotoService::DISK);
});

function rcpUser(string $role = 'officer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function rcpFarmer(?User $by = null, string $nid = 'PDK119AW'): Farmer
{
    static $n = 0;
    $n++;
    $group = (new GroupService)->create(array_merge(testLocation(), ['name' => 'Recapture Club '.$n, 'type' => 'CLUB']));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Lemson Ziwa',
        'national_id' => $nid,
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 45,
        'household_size' => 4,
    ], $by);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function rcpFinger(array $overrides = []): array
{
    return array_merge([
        'finger' => FingerPosition::RIGHT_THUMB->value,
        'template_format' => TemplateFormat::ISO_19794_2->value,
        'template' => base64_encode(str_repeat('a', 380)),
        'quality' => 82,
        'device_serial' => 'HSDU03P-00417',
    ], $overrides);
}

/**
 * @param  list<string>  $scope
 */
function rcpAllow(Farmer $farmer, array $scope, string $reason = 'Photo of the wrong person'): string
{
    return actingAs(rcpUser('admin'))
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture-permits", ['scope' => $scope, 'reason' => $reason])
        ->assertCreated()
        ->json('data.id');
}

it('lets only somebody with the grant allow a recapture, and wants a reason', function () {
    $farmer = rcpFarmer();

    actingAs(rcpUser('officer'))
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture-permits", ['scope' => ['DETAILS'], 'reason' => 'x'])
        ->assertForbidden();

    actingAs(rcpUser('admin'))
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture-permits", ['scope' => ['DETAILS']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);
});

it('tells the phone a recapture is allowed when it scans the card', function () {
    $farmer = rcpFarmer();
    $permitId = rcpAllow($farmer, ['DETAILS', 'PHOTO']);

    $verified = actingAs(rcpUser())
        ->postJson('/api/v1/verification/lookup', ['national_id' => 'PDK119AW'])
        ->assertOk()
        ->json('data.verified');

    expect($verified['recapture']['permit_id'])->toBe($permitId)
        ->and($verified['recapture']['scope'])->toBe(['DETAILS', 'PHOTO'])
        ->and($verified['recapture']['reason'])->toBe('Photo of the wrong person');
});

it('redoes the details on the same farmer and keeps the old values', function () {
    $farmer = rcpFarmer();
    $permitId = rcpAllow($farmer, ['DETAILS'], 'Name and phone typed wrong');

    actingAs(rcpUser())
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture", [
            'recapture_permit_id' => $permitId,
            'device' => 'TECNO KI5',
            'full_name' => 'Lemson Ziwa Banda',
            'phone' => '0999123456',
            'age' => 45,
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $farmer->id)
        ->assertJsonPath('data.full_name', 'Lemson Ziwa Banda');

    $revision = FarmerRevision::query()->sole();
    expect($revision->part)->toBe('DETAILS')
        ->and($revision->source)->toBe('HANDSET')
        ->and($revision->changes)->toBe([
            'full_name' => ['Lemson Ziwa', 'Lemson Ziwa Banda'],
            'phone' => ['0888123456', '0999123456'],
        ])
        ->and(Farmer::query()->count())->toBe(1)
        ->and($farmer->fresh()->recapture_count)->toBe(1)
        ->and(RecapturePermit::query()->sole()->close_reason)->toBe('COMPLETED');
});

it('refuses a part the permit does not cover, and a permit that has expired', function () {
    $farmer = rcpFarmer();
    $permitId = rcpAllow($farmer, ['PHOTO']);

    actingAs(rcpUser())
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture", ['recapture_permit_id' => $permitId, 'full_name' => 'Other'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['recapture_permit_id']);

    RecapturePermit::query()->update(['expires_at' => now()->subMinute(), 'scope' => ['DETAILS']]);

    actingAs(rcpUser())
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture", ['recapture_permit_id' => $permitId, 'full_name' => 'Other'])
        ->assertStatus(422);

    expect($farmer->fresh()->full_name)->toBe('Lemson Ziwa');
});

it('replaces the whole set of fingers under a permit, for an officer who may not recapture alone', function () {
    $farmer = rcpFarmer();
    $officer = rcpUser();
    foreach (['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX', 'LEFT_INDEX'] as $finger) {
        actingAs($officer)->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", rcpFinger(['finger' => $finger]))->assertCreated();
    }

    // Without a permit: refused, as before.
    actingAs($officer)
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", rcpFinger(['template' => base64_encode(str_repeat('b', 380))]))
        ->assertStatus(422);

    $permitId = rcpAllow($farmer, ['FINGERPRINTS'], 'Fingers of the wrong person');
    foreach (['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'] as $finger) {
        actingAs($officer)
            ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", rcpFinger([
                'finger' => $finger,
                'template' => base64_encode(str_repeat('b', 380)),
                'recapture_permit_id' => $permitId,
            ]))
            ->assertCreated();
    }

    // The old four went; the new three are on file.
    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->count())->toBe(3)
        ->and(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->pluck('finger')->map->value->all())->not->toContain('LEFT_INDEX');

    $revision = FarmerRevision::query()->where('part', 'FINGERPRINTS')->sole();
    expect($revision->changes['removed'])->toHaveCount(4)
        ->and(json_encode($revision->changes))->not->toContain(base64_encode(str_repeat('a', 380)))
        ->and(RecapturePermit::query()->sole()->close_reason)->toBe('COMPLETED');
});

it('records a recaptured photo, old and new, without the image', function () {
    $farmer = rcpFarmer();
    $officer = rcpUser();
    actingAs($officer)->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg', 240, 320)])->assertCreated();
    $old = $farmer->fresh()->photo_sha256;

    $permitId = rcpAllow($farmer, ['PHOTO']);
    actingAs($officer)->post("/api/v1/farmers/{$farmer->id}/photo", [
        'photo' => UploadedFile::fake()->image('b.jpg', 300, 400),
        'recapture_permit_id' => $permitId,
    ])->assertCreated();

    $revision = FarmerRevision::query()->sole();
    expect($revision->part)->toBe('PHOTO')
        ->and($revision->changes['old']['sha256'])->toBe($old)
        ->and($revision->changes['new']['sha256'])->toBe($farmer->fresh()->photo_sha256);
});

it('shows the trail on the console', function () {
    $farmer = rcpFarmer();
    $permitId = rcpAllow($farmer, ['DETAILS', 'PHOTO']);
    actingAs(rcpUser())->postJson("/api/v1/farmers/{$farmer->id}/recapture", ['recapture_permit_id' => $permitId, 'age' => 46])->assertOk();

    $trail = actingAs(rcpUser('mne'))->getJson("/api/v1/farmers/{$farmer->id}/recaptures")->assertOk()->json('data');

    expect($trail['active']['id'])->toBe($permitId)
        ->and($trail['active']['done'])->toBe(['DETAILS'])
        ->and($trail['revisions'][0]['changes'])->toBe(['age' => [45, 46]]);
});

it('lets a new permit replace an open one, and revokes on request', function () {
    $farmer = rcpFarmer();
    $first = rcpAllow($farmer, ['DETAILS']);
    $second = rcpAllow($farmer, ['PHOTO']);

    expect(RecapturePermit::find($first)->close_reason)->toBe('REPLACED');

    actingAs(rcpUser('admin'))->postJson("/api/v1/recapture-permits/{$second}/revoke")->assertOk();
    expect(RecapturePermit::find($second)->close_reason)->toBe('REVOKED');
});

it('frees the PMU line when a farmer is deleted, and releases lines already stuck', function () {
    $farmer = rcpFarmer();
    $location = testLocation();
    $line = (new RosterEntry)->forceFill([
        'source_file' => 'list.xlsx', 'source_sheet' => 'Balaka', 'source_row' => 2, 'source_name' => 'Lemson Ziwa',
        'national_id_well_formed' => true, 'district_id' => $location['district_id'],
        'farmer_id' => $farmer->id, 'match_state' => RosterMatchState::MATCHED,
        'match_method' => RosterMatchMethod::NATIONAL_ID, 'matched_at' => now(),
    ]);
    $line->save();

    actingAs(rcpUser('admin'))->deleteJson("/api/v1/farmers/{$farmer->id}")->assertNoContent();
    expect($line->fresh()->match_state)->toBe(RosterMatchState::UNMATCHED);

    // A line left stuck by an older delete.
    $stuck = (new RosterEntry)->forceFill([
        'source_file' => 'list.xlsx', 'source_sheet' => 'Balaka', 'source_row' => 3, 'source_name' => 'Stuck',
        'national_id_well_formed' => true, 'district_id' => $location['district_id'],
        'match_state' => RosterMatchState::MATCHED, 'match_method' => RosterMatchMethod::NATIONAL_ID,
    ]);
    $stuck->save();

    artisan('roster:release-orphans')->expectsOutputToContain('Dry run: 1')->assertSuccessful();
    expect($stuck->fresh()->match_state)->toBe(RosterMatchState::MATCHED);
    artisan('roster:release-orphans --commit')->assertSuccessful();
    expect($stuck->fresh()->match_state)->toBe(RosterMatchState::UNMATCHED);
});

it('gives a phone back only the records its officer verified', function () {
    $mine = rcpUser();
    rcpFarmer($mine, 'MINE0001');
    rcpFarmer($mine, 'MINE0002');
    rcpFarmer(rcpUser(), 'THEIRS01');

    $records = actingAs($mine)->getJson('/api/v1/verification/my-records')->assertOk()->json();

    expect($records['meta']['total'])->toBe(2)
        ->and(collect($records['data'])->pluck('national_id')->sort()->values()->all())->toBe(['MINE0001', 'MINE0002'])
        ->and($records['data'][0])->toHaveKeys(['group_id', 'roster_entry_id', 'fingerprint_count', 'has_photo', 'client_reference']);
});

it('lets the field officer start a recapture themselves, flagged as such', function () {
    $farmer = rcpFarmer();
    $officer = rcpUser();

    $permit = actingAs($officer)
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture-permits/field", ['scope' => ['DETAILS'], 'reason' => 'Name typed wrong'])
        ->assertCreated()
        ->json('data');

    expect($permit['granted_by'])->toBe($officer->name)
        ->and(RecapturePermit::query()->sole()->self_granted)->toBeTrue();

    actingAs($officer)
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture", ['recapture_permit_id' => $permit['permit_id'], 'full_name' => 'Lemson Banda'])
        ->assertOk();

    $ids = actingAs(rcpUser('admin'))->getJson('/api/v1/farmers?recapture=field')->json('data.*.id');
    expect($ids)->toBe([$farmer->id]);
});

it('refuses a field recapture to somebody who may not verify farmers', function () {
    $farmer = rcpFarmer();

    actingAs(rcpUser('mne'))
        ->postJson("/api/v1/farmers/{$farmer->id}/recapture-permits/field", ['scope' => ['DETAILS'], 'reason' => 'x'])
        ->assertForbidden();
});

it('keeps an edit made on the console in the same history, flagged as edited on the web', function () {
    $farmer = rcpFarmer();
    $admin = rcpUser('admin');

    // The edit form sends the whole record; only the name changed.
    actingAs($admin)->patchJson("/api/v1/farmers/{$farmer->id}", [
        'group_id' => $farmer->group_id,
        'full_name' => 'Lemson Z. Banda',
        'national_id' => $farmer->national_id,
        'phone' => $farmer->phone,
        'gender' => $farmer->gender,
        'age' => $farmer->age,
        'household_size' => $farmer->household_size,
    ])->assertOk();

    $revision = FarmerRevision::query()->sole();
    expect($revision->source)->toBe('WEB')
        ->and($revision->changes['full_name'])->toBe(['Lemson Ziwa', 'Lemson Z. Banda'])
        ->and($revision->actor_id)->toBe($admin->id);

    $row = actingAs($admin)->getJson('/api/v1/farmers?recapture=web')->json('data.0');
    expect($row['id'])->toBe($farmer->id)
        ->and($row['edited_on_web'])->toBeTrue();
});

/**
 * 2026-11-19, found in the field: a fingers-only recapture took no new photo,
 * so "Send to PC" sent none and the PC refused. And the fingerprint desk never
 * listed, or used the permit of, somebody whose (wrong) fingers were 3 of 3.
 */
function rcpWithPhoto(Farmer $farmer): Farmer
{
    Storage::disk(FarmerPhotoService::DISK)->put("photos/{$farmer->id}.jpg", 'jpeg-bytes-on-file');
    $farmer->forceFill(['photo_path' => "photos/{$farmer->id}.jpg"])->save();

    return $farmer;
}

it('lets the PC check the face against the photo on file when the phone sends none', function () {
    $farmer = rcpWithPhoto(rcpFarmer());
    rcpAllow($farmer, ['FINGERPRINTS'], 'Fingers of the wrong person');

    $pc = rcpUser();
    $phone = rcpUser();
    $opened = actingAs($pc)->postJson('/api/v1/remote-capture/station', ['label' => 'Desk 1'])->assertCreated();
    $station = $opened->json('data.id');
    actingAs($phone)->postJson('/api/v1/remote-capture/pair', ['code' => $opened->json('data.pair_code')])->assertOk();

    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', [
        'station_id' => $station,
        'client_reference' => 'recapture-1',
        'full_name' => $farmer->full_name,
        'national_id' => strtolower($farmer->national_id),
        'fingers' => ['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'],
    ])->assertCreated()->json('data.id');

    actingAs($pc)->getJson("/api/v1/remote-capture/stations/{$station}/waiting")
        ->assertOk()
        ->assertJsonPath('data.0.photo', base64_encode('jpeg-bytes-on-file'))
        ->assertJsonPath('data.0.photo_source', 'ON_FILE');

    actingAs($pc)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => true,
        'captures' => [rcpFinger(), rcpFinger(['finger' => 'LEFT_THUMB']), rcpFinger(['finger' => 'RIGHT_INDEX'])],
    ])->assertOk();

    expect(AuditEvent::query()->where('action', 'remote_capture.completed')->first()->meta['identity_check'])
        ->toBe('PHOTO_ON_FILE');
});

it('still refuses at the PC when there is no photo from the phone and none on file', function () {
    $pc = rcpUser();
    $phone = rcpUser();
    $opened = actingAs($pc)->postJson('/api/v1/remote-capture/station')->assertCreated();
    $station = $opened->json('data.id');
    actingAs($phone)->postJson('/api/v1/remote-capture/pair', ['code' => $opened->json('data.pair_code')])->assertOk();

    $id = actingAs($phone)->postJson('/api/v1/remote-capture/requests', [
        'station_id' => $station,
        'client_reference' => 'nobody-1',
        'full_name' => 'Nobody Known',
        'national_id' => 'ZZ99ZZ99',
        'fingers' => ['RIGHT_THUMB'],
    ])->assertCreated()->json('data.id');

    actingAs($pc)->getJson("/api/v1/remote-capture/stations/{$station}/waiting")
        ->assertJsonPath('data.0.photo', null)
        ->assertJsonPath('data.0.photo_source', null);

    actingAs($pc)->postJson("/api/v1/remote-capture/requests/{$id}/complete", [
        'face_confirmed' => true,
        'captures' => [rcpFinger()],
    ])->assertUnprocessable()->assertJsonValidationErrors('face_confirmed');
});

it('puts somebody with a full set and an open fingerprint recapture in the desk queue', function () {
    $officer = rcpUser();
    $full = rcpFarmer(null, 'AA11BB22');
    $other = rcpFarmer(null, 'CC33DD44');
    foreach (['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'] as $finger) {
        actingAs(rcpUser('admin'))->postJson("/api/v1/farmers/{$full->id}/fingerprints", rcpFinger(['finger' => $finger, 'captured_via' => 'HANDSET']))->assertCreated();
        actingAs(rcpUser('admin'))->postJson("/api/v1/farmers/{$other->id}/fingerprints", rcpFinger(['finger' => $finger, 'captured_via' => 'HANDSET']))->assertCreated();
    }

    $queue = fn () => collect(actingAs($officer)->getJson('/api/v1/farmers?fingers=pending')->assertOk()->json('data'))->pluck('id');

    expect($queue())->not->toContain($full->id);

    $permit = rcpAllow($full, ['FINGERPRINTS'], 'Fingers of the wrong person');
    expect($queue())->toContain($full->id)->not->toContain($other->id);

    // The desk redoes the set under the permit; once done it leaves the queue.
    foreach (['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'] as $finger) {
        actingAs($officer)->postJson("/api/v1/farmers/{$full->id}/fingerprints", rcpFinger([
            'finger' => $finger,
            'captured_via' => 'HANDSET',
            'recapture_permit_id' => $permit,
        ]))->assertCreated();
    }

    expect(RecapturePermit::query()->find($permit)->closed_at)->not->toBeNull()
        ->and($queue())->not->toContain($full->id);
});

/**
 * @param  list<string>  $fingers
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function rcpSet(array $fingers, string $byte = 'b', array $extra = []): array
{
    return array_merge([
        'captured_via' => 'DESK',
        'identity_check' => 'NATIONAL_ID',
        'confirm_national_id' => 'PDK119AW',
        'fingers' => array_map(fn (string $finger) => [
            'finger' => $finger,
            'template_format' => TemplateFormat::ISO_19794_2->value,
            'template' => base64_encode(str_repeat($byte, 380)),
            'quality' => 75,
            'device_model' => 'ZKTeco ZK9500',
        ], $fingers),
    ], $extra);
}

it('saves a set of desk fingers together for a new beneficiary', function () {
    $farmer = rcpFarmer();

    actingAs(rcpUser())
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX']))
        ->assertCreated()
        ->assertJsonPath('meta.enrolled', true)
        ->assertJsonCount(3, 'data');

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->pluck('identity_check')->unique()->all())->toBe(['NATIONAL_ID']);
});

it('replaces the old set under a permit only when the new set is complete, else changes nothing', function () {
    $farmer = rcpFarmer();
    $officer = rcpUser();
    foreach (['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX', 'LEFT_INDEX'] as $finger) {
        actingAs($officer)->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", rcpFinger(['finger' => $finger]))->assertCreated();
    }
    $permit = rcpAllow($farmer, ['FINGERPRINTS'], 'Fingers of the wrong person');

    // Two fingers is short of the three required: refused, the old four stay.
    actingAs($officer)
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB', 'LEFT_THUMB'], 'b', ['recapture_permit_id' => $permit]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('fingers');

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->count())->toBe(4)
        ->and(RecapturePermit::query()->find($permit)->closed_at)->toBeNull()
        ->and(FarmerRevision::query()->where('part', 'FINGERPRINTS')->count())->toBe(0);

    // The full set: the old four go, the new three are on file, permit done.
    actingAs($officer)
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB', 'LEFT_THUMB', 'LEFT_RING'], 'b', ['recapture_permit_id' => $permit]))
        ->assertCreated();

    $fingers = FarmerFingerprint::query()->where('farmer_id', $farmer->id)->pluck('finger')->map->value->sort()->values()->all();
    expect($fingers)->toBe(['LEFT_RING', 'LEFT_THUMB', 'RIGHT_THUMB'])
        ->and(RecapturePermit::query()->find($permit)->close_reason)->toBe('COMPLETED');
});

it('lets an administrator replace chosen fingers without a permit, and refuses an officer', function () {
    $farmer = rcpFarmer();
    $officer = rcpUser();
    actingAs($officer)->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB', 'LEFT_THUMB', 'RIGHT_INDEX'], 'a'))->assertCreated();

    // An officer may not replace a finger on file; nothing in the set is saved.
    actingAs($officer)
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['LEFT_INDEX', 'RIGHT_THUMB'], 'b'))
        ->assertStatus(422);
    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->count())->toBe(3);

    // An administrator replaces just the thumb; the other two stay as they were.
    actingAs(rcpUser('admin'))
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB'], 'c'))
        ->assertCreated();

    $thumb = FarmerFingerprint::query()->where('farmer_id', $farmer->id)->where('finger', 'RIGHT_THUMB')->sole();
    expect((string) $thumb->template)->toBe(base64_encode(str_repeat('c', 380)))
        ->and(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->count())->toBe(3);
});

it('refuses a desk set without an identity check, or with the same finger twice', function () {
    $farmer = rcpFarmer();

    actingAs(rcpUser())
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB'], 'b', ['identity_check' => null, 'confirm_national_id' => null]))
        ->assertStatus(422)->assertJsonValidationErrors('identity_check');

    actingAs(rcpUser())
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints/set", rcpSet(['RIGHT_THUMB', 'RIGHT_THUMB']))
        ->assertStatus(422);

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->count())->toBe(0);
});
