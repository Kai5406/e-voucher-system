<?php

use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\GroupVillageHead;
use App\Models\Role;
use App\Models\Section;
use App\Models\TraditionalAuthority;
use App\Models\User;
use App\Models\Village;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function syncActor(string $role = 'officer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * A second district with its own full branch, so district scoping has
 * something to exclude. The Pest helpers build the first one (LLW).
 *
 * @return array{district: District, village: Village, section: Section}
 */
function otherDistrictBranch(): array
{
    $district = testDistrict('BLK', 'Balaka', '901');
    $epa = ExtensionPlanningArea::create([
        'district_id' => $district->id, 'code' => 'EPA-BLK', 'name' => 'Balaka EPA',
    ]);
    $ta = TraditionalAuthority::create([
        'district_id' => $district->id, 'code' => 'TA-BLK', 'name' => 'Balaka TA',
    ]);
    $gvh = GroupVillageHead::create(['ta_id' => $ta->id, 'code' => 'GVH-BLK', 'name' => 'Balaka GVH']);
    $village = Village::create(['gvh_id' => $gvh->id, 'code' => 'VIL-BLK', 'name' => 'Balaka Village']);
    $section = Section::create(['epa_id' => $epa->id, 'code' => 'SEC-BLK', 'name' => 'Balaka Section']);
    $village->sections()->attach($section->id);

    return ['district' => $district, 'village' => $village, 'section' => $section];
}

it('hands a device the whole tree in one call', function () {
    $village = testVillage();
    $section = testSection();
    $village->sections()->attach($section->id);

    $response = actingAs(syncActor(), 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertOk();

    expect($response->json('full'))->toBeTrue()
        ->and($response->json('since'))->toBeNull()
        ->and($response->json('cursor'))->not->toBeNull()
        ->and($response->json('counts'))->toMatchArray([
            'districts' => 1,
            'epas' => 1,
            'tas' => 1,
            'gvhs' => 1,
            'sections' => 1,
            'villages' => 1,
            'section_village' => 1,
        ]);

    // Each row carries its parent key, so a client can rebuild the tree
    // without a second lookup.
    expect($response->json('data.villages.0.gvh_id'))->toBe($village->gvh_id)
        ->and($response->json('data.section_village.0'))->toMatchArray([
            'section_id' => $section->id,
            'village_id' => $village->id,
        ]);
});

it('orders the payload parent before child', function () {
    testVillage();
    testSection();

    $keys = array_keys(actingAs(syncActor(), 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertOk()
        ->json('data'));

    // A client applying the payload top to bottom must never meet a foreign
    // key before the row it points at.
    expect(array_search('districts', $keys, true))->toBeLessThan(array_search('epas', $keys, true))
        ->and(array_search('tas', $keys, true))->toBeLessThan(array_search('gvhs', $keys, true))
        ->and(array_search('gvhs', $keys, true))->toBeLessThan(array_search('villages', $keys, true))
        ->and(array_search('epas', $keys, true))->toBeLessThan(array_search('sections', $keys, true));
});

it('narrows the tree to one district', function () {
    $village = testVillage();
    $section = testSection();
    $village->sections()->attach($section->id);
    $other = otherDistrictBranch();

    $response = actingAs(syncActor(), 'sanctum')
        ->getJson("/api/v1/locations/sync?district_id={$other['district']->id}")
        ->assertOk();

    expect($response->json('district_id'))->toBe($other['district']->id)
        ->and($response->json('counts.districts'))->toBe(1)
        ->and($response->json('data.districts.0.id'))->toBe($other['district']->id)
        ->and($response->json('data.villages.0.id'))->toBe($other['village']->id)
        ->and($response->json('counts.villages'))->toBe(1)
        ->and($response->json('counts.section_village'))->toBe(1);

    // Regions ride along whole — three rows nationally, and a scoped mirror
    // still has to resolve its own district's region.
    expect($response->json('counts.regions'))->toBe($response->json('totals.regions'));
});

it('answers 304 when the device is already current', function () {
    testVillage();
    // Past the window in which the fingerprint deliberately refuses to repeat
    // itself — see the volatility guard below.
    $this->travel(5)->seconds();

    $actor = syncActor();
    $etag = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertOk()
        ->headers->get('ETag');

    expect($etag)->not->toBeNull();

    actingAs($actor, 'sanctum')
        ->withHeaders(['If-None-Match' => $etag])
        ->getJson('/api/v1/locations/sync')
        ->assertStatus(304);
});

it('answers 304 to a device polling with the cursor it was given', function () {
    // The test above polls with no `?since=`, which is only ever the first
    // request a handset makes. Every poll after that carries the cursor from
    // the previous response, and the fingerprint folds `since` in — so a cursor
    // that moves on its own gives every poll a different ETag and 304 becomes
    // unreachable for exactly the devices it exists to spare.
    //
    // That is not hypothetical: the cursor was `now()` and this is the loop a
    // field handset actually runs.
    testVillage();
    $this->travel(5)->seconds();

    $actor = syncActor();

    $first = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertOk();

    $cursor = $first->json('cursor');
    expect($cursor)->not->toBeNull();

    // Time has to move between the polls, and moving it is the point. Laravel
    // freezes the clock for a test, so a cursor stamped from now() looks
    // perfectly stable here while drifting on every real request — which is how
    // this went unnoticed. Advance, and a clock-derived cursor gives itself
    // away.
    $this->travel(2)->seconds();

    $second = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync?since='.urlencode($cursor))
        ->assertOk();

    // The cursor has to survive a round trip unchanged, or the next poll asks
    // yet another question and the ETag can never settle.
    expect($second->json('cursor'))->toBe($cursor);

    $this->travel(2)->seconds();

    actingAs($actor, 'sanctum')
        ->withHeaders(['If-None-Match' => $second->headers->get('ETag')])
        ->getJson('/api/v1/locations/sync?since='.urlencode($cursor))
        ->assertStatus(304);
});

it('never answers 304 while the tree has just been written', function () {
    // These timestamps are second-precision, so immediately after a write we
    // cannot tell "nothing changed" from "changed again inside the same
    // second". The fingerprint refuses to repeat itself until the data has
    // settled, which costs one extra payload and cannot silently lose an edit.
    testVillage();

    $actor = syncActor();
    $etag = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertOk()
        ->headers->get('ETag');

    actingAs($actor, 'sanctum')
        ->withHeaders(['If-None-Match' => $etag])
        ->getJson('/api/v1/locations/sync')
        ->assertOk();
});

it('changes the etag when the tree changes', function () {
    $village = testVillage();
    $actor = syncActor();

    // Both reads are taken from settled data, so this asserts the fingerprint
    // itself moved — not merely that the volatility guard fired.
    $this->travel(5)->seconds();
    $before = actingAs($actor, 'sanctum')->getJson('/api/v1/locations/sync')->headers->get('ETag');

    $village->update(['name' => 'Renamed Village']);

    $this->travel(5)->seconds();
    $after = actingAs($actor, 'sanctum')->getJson('/api/v1/locations/sync')->headers->get('ETag');

    expect($after)->not->toBe($before);
});

it('returns only what changed after the cursor', function () {
    $village = testVillage();
    testSection();
    $actor = syncActor();

    $cursor = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertOk()
        ->json('cursor');

    $village->update(['name' => 'Renamed Village']);

    $delta = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync?since='.urlencode($cursor))
        ->assertOk();

    expect($delta->json('full'))->toBeFalse()
        ->and($delta->json('counts.villages'))->toBe(1)
        ->and($delta->json('data.villages.0.name'))->toBe('Renamed Village');
});

it('reports full totals on a delta so a device can spot a deletion', function () {
    // Deletions cannot appear in a delta — no soft deletes on these tables and
    // nothing left behind to send. `totals` is the client's only signal, so it
    // must describe the whole scope even when `data` is a narrow window.
    $village = testVillage();
    $second = Village::create([
        'gvh_id' => $village->gvh_id, 'code' => 'VIL-TEST-2', 'name' => 'Second Village',
    ]);
    $actor = syncActor();

    $cursor = actingAs($actor, 'sanctum')->getJson('/api/v1/locations/sync')->json('cursor');

    $second->delete();

    $delta = actingAs($actor, 'sanctum')
        ->getJson('/api/v1/locations/sync?since='.urlencode($cursor))
        ->assertOk();

    // `counts` is not asserted here: the delta window is inclusive of its
    // boundary second, so a row created in the same second as the cursor is
    // legitimately re-sent. `totals` is the assertion that matters — it is the
    // only place the deletion shows up at all.
    $returnedIds = array_column($delta->json('data.villages'), 'id');
    expect($delta->json('totals.villages'))->toBe(1)
        ->and($returnedIds)->not->toContain($second->id);
});

it('rejects a malformed cursor', function () {
    actingAs(syncActor(), 'sanctum')
        ->getJson('/api/v1/locations/sync?since=whenever')
        ->assertStatus(422)
        ->assertJsonValidationErrors('since');
});

it('rejects an unknown district', function () {
    actingAs(syncActor(), 'sanctum')
        ->getJson('/api/v1/locations/sync?district_id='.fake()->uuid())
        ->assertStatus(422)
        ->assertJsonValidationErrors('district_id');
});

it('is closed to a user without locations.view', function () {
    $stranger = User::factory()->create();

    actingAs($stranger, 'sanctum')
        ->getJson('/api/v1/locations/sync')
        ->assertForbidden();
});
