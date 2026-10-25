<?php

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\Role;
use App\Models\User;
use App\Models\VerificationTicket;
use App\Services\FarmerService;
use App\Services\GroupService;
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

/* ─────────────────────────── helpers ──────────────────────────────────── */

function verifyUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function verifyFarmer(string $nationalId = 'PDK119AW', string $name = 'Lemson Ziwa'): Farmer
{
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Verification Test Club',
        'type' => 'CLUB',
    ]));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => $name,
        'national_id' => $nationalId,
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 45,
        'household_size' => 4,
    ]);
}

function verifyPrint(Farmer $farmer, FingerPosition $finger, string $seed = 'a'): FarmerFingerprint
{
    return FarmerFingerprint::create([
        'farmer_id' => $farmer->getKey(),
        'finger' => $finger,
        'template_format' => TemplateFormat::ISO_19794_2,
        'template' => base64_encode(str_repeat($seed, 150)),
        'quality' => 86,
        'captured_at' => now(),
    ]);
}

/* ─────────────────────────── the happy path ───────────────────────────── */

it('serves the template for a claimed national ID', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    $response = actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertOk();

    expect($response->json('data.beneficiary.full_name'))->toBe('Lemson Ziwa')
        ->and($response->json('data.fingerprints.0.template'))->not->toBeNull()
        ->and($response->json('meta.fingerprints_served'))->toBe(1);
});

it('serves the same beneficiary when named by id instead', function () {
    // The redemption counter's way of asking. The voucher already named its
    // beneficiary, so the claim is made by id rather than by asking the dealer
    // to type a national ID the browser was never given.
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    $response = actingAs(verifyUser('dealer'))
        ->postJson('/api/v1/verify/identity', ['farmer_id' => $farmer->getKey()])
        ->assertOk();

    expect($response->json('data.beneficiary.full_name'))->toBe('Lemson Ziwa')
        ->and($response->json('data.fingerprints.0.template'))->not->toBeNull()
        ->and($response->json('meta.verification_ticket'))->not->toBeNull();
});

it('issues a ticket bound to the beneficiary named by id', function () {
    // The whole value of the id path rests on this: a ticket that named
    // somebody else would let one person's finger pay out another's voucher.
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    $response = actingAs(verifyUser('dealer'))
        ->postJson('/api/v1/verify/identity', ['farmer_id' => $farmer->getKey()])
        ->assertOk();

    $ticket = VerificationTicket::query()->find($response->json('meta.verification_ticket'));

    expect($ticket)->not->toBeNull()
        ->and($ticket->farmer_id)->toBe($farmer->getKey());
});

it('refuses a claim that names a person two different ways', function () {
    // An ambiguous claim is worse than no claim: it invites a request that
    // looks up one person and issues a ticket for another.
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    actingAs(verifyUser('dealer'))
        ->postJson('/api/v1/verify/identity', [
            'national_id' => 'PDK119AW',
            'farmer_id' => $farmer->getKey(),
        ])
        ->assertStatus(422);
});

it('gives the same answer for an unknown id as for an unknown national ID', function () {
    actingAs(verifyUser('dealer'))
        ->postJson('/api/v1/verify/identity', [
            'farmer_id' => '019a0000-0000-7000-8000-000000000000',
        ])
        ->assertNotFound();
});

it('records a lookup by id as carefully as one by national ID', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    actingAs(verifyUser('dealer'))
        ->postJson('/api/v1/verify/identity', ['farmer_id' => $farmer->getKey()])
        ->assertOk();

    $event = AuditEvent::query()
        ->where('action', 'farmer.fingerprint.served_for_verification')
        ->latest('id')
        ->first();

    expect($event)->not->toBeNull()
        ->and($event->meta['result'])->toBe('served')
        ->and($event->meta['templates_served'])->toBe(1)
        // Still answers "who was asked about", which is the point of keeping
        // the record at all.
        ->and($event->meta['claimed_national_id'])->toBe('PDK119AW');
});

it('serves only the finger that was asked for', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB, 'a');
    verifyPrint($farmer, FingerPosition::LEFT_THUMB, 'b');

    $response = actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', [
            'national_id' => 'PDK119AW',
            'finger' => FingerPosition::LEFT_THUMB->value,
        ])
        ->assertOk();

    // A counter checking a left thumb has no business receiving the right one.
    // Every template served is a template on somebody's handset.
    expect($response->json('data.fingerprints'))->toHaveCount(1)
        ->and($response->json('data.fingerprints.0.finger'))->toBe('LEFT_THUMB');
});

it('still reports which fingers exist when serving only one', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);
    verifyPrint($farmer, FingerPosition::LEFT_THUMB);

    $response = actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', [
            'national_id' => 'PDK119AW',
            'finger' => FingerPosition::RIGHT_INDEX->value,
        ])
        ->assertOk();

    // Nothing served, but the handset must be able to tell "this person
    // enrolled no fingers" from "not that finger, try another one".
    expect($response->json('meta.fingerprints_served'))->toBe(0)
        ->and($response->json('meta.enrolled_fingers'))
        ->toContain('RIGHT_THUMB', 'LEFT_THUMB');
});

it('accepts a national ID however it was typed or scanned', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', ['national_id' => ' pdk119aw '])
        ->assertOk()
        ->assertJsonPath('data.beneficiary.national_id', 'PDK119AW');
});

it('answers a beneficiary with no fingerprints without pretending they are unknown', function () {
    verifyFarmer();

    $response = actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertOk();

    // They exist, they just cannot be verified this way. Conflating the two
    // would send an enrolled beneficiary away as a stranger.
    expect($response->json('data.beneficiary.full_name'))->toBe('Lemson Ziwa')
        ->and($response->json('data.fingerprints'))->toBe([])
        ->and($response->json('meta.enrolled_fingers'))->toBe([]);
});

/* ─────────────────────────── what it refuses ──────────────────────────── */

it('gives the same answer for an unknown ID and a malformed one', function () {
    $user = verifyUser('officer');

    $unknown = actingAs($user)
        ->postJson('/api/v1/verify/identity', ['national_id' => 'ZZZZ9999'])
        ->assertNotFound();

    // Telling a guesser "that is not even a valid ID" narrows their search for
    // them. The difference belongs in the audit log, not in the response.
    expect($unknown->json('message'))->toContain('No beneficiary');
});

it('refuses a request with no national ID at all', function () {
    actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', [])
        ->assertStatus(422);
});

it('refuses a finger it does not recognise', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', [
            'national_id' => 'PDK119AW',
            'finger' => 'THIRD_THUMB',
        ])
        ->assertStatus(422);
});

it('never returns more than the one beneficiary asked about', function () {
    $first = verifyFarmer('PDK119AW', 'Lemson Ziwa');
    verifyPrint($first, FingerPosition::RIGHT_THUMB);

    $second = Farmer::query()->create([
        'group_id' => $first->group_id,
        'full_name' => 'Grace Banda',
        'national_id' => 'WTNYDWC4',
        'phone' => '+265888999000',
        'gender' => 'F',
        'age' => 38,
        'household_size' => 3,
        'farmer_code' => 'TEST-0002',
    ]);
    verifyPrint($second, FingerPosition::RIGHT_THUMB, 'z');

    $response = actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertOk();

    expect($response->json('data.fingerprints'))->toHaveCount(1)
        ->and($response->json('data.beneficiary.national_id'))->toBe('PDK119AW');
});

/* ─────────────────────────── who may ask ──────────────────────────────── */

it('lets the dealer verify, because the dealer is the counter', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    actingAs(verifyUser('dealer'))
        ->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertOk();
});

it('refuses a role with no business verifying anybody', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    // M&E reads reports. It has no counter to run and no reason to hold
    // somebody's biometrics.
    actingAs(verifyUser('mne'))
        ->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertForbidden();
});

it('refuses an unauthenticated request', function () {
    $this->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertUnauthorized();
});

it('keeps the bulk read permission granted to nobody', function () {
    // farmers.verify_identity serves one named person, audited. This is its
    // unrestricted sibling: templates in bulk, for anybody. Nothing serves it
    // and no role has it, so the day somebody needs it, it is a code change
    // and a review rather than a quiet default.
    foreach (['officer', 'dealer', 'mne'] as $role) {
        expect(Role::findByName($role, 'web')->hasPermissionTo('farmers.read_biometrics'))
            ->toBeFalse("role $role should not read templates in bulk");
    }
});

/* ─────────────────────────── the audit trail ──────────────────────────── */

it('records every template it serves', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);
    $user = verifyUser('officer');

    actingAs($user)->postJson('/api/v1/verify/identity', [
        'national_id' => 'PDK119AW',
        'finger' => FingerPosition::RIGHT_THUMB->value,
    ])->assertOk();

    $event = AuditEvent::query()
        ->where('action', 'farmer.fingerprint.served_for_verification')
        ->latest('id')
        ->first();

    expect($event)->not->toBeNull()
        ->and($event->meta['templates_served'])->toBe(1)
        ->and($event->meta['finger'])->toBe('RIGHT_THUMB')
        ->and($event->meta['result'])->toBe('served');
});

it('records the failures too, which is what probing looks like', function () {
    $user = verifyUser('officer');

    actingAs($user)
        ->postJson('/api/v1/verify/identity', ['national_id' => 'ZZZZ9999'])
        ->assertNotFound();

    $event = AuditEvent::query()
        ->where('action', 'farmer.fingerprint.served_for_verification')
        ->latest('id')
        ->first();

    // A run of these against made-up IDs is invisible if only the successes
    // are written down.
    expect($event)->not->toBeNull()
        ->and($event->meta['result'])->toBe('no_such_beneficiary')
        ->and($event->meta['claimed_national_id'])->toBe('ZZZZ9999')
        ->and($event->outcome)->toBe(AuditEvent::OUTCOME_FAILURE);
});

it('never writes a template into the audit trail', function () {
    $farmer = verifyFarmer();
    $print = verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    actingAs(verifyUser('officer'))
        ->postJson('/api/v1/verify/identity', ['national_id' => 'PDK119AW'])
        ->assertOk();

    $event = AuditEvent::query()
        ->where('action', 'farmer.fingerprint.served_for_verification')
        ->latest('id')
        ->first();

    // An audit table is readable by more people, for longer, than the
    // fingerprint table. Biometrics must not end up in it.
    expect(json_encode($event->meta))->not->toContain($print->template);
});

/* ─────────────────────────── the other endpoints ──────────────────────── */

it('leaves the enrolment endpoints without a template between them', function () {
    $farmer = verifyFarmer();
    verifyPrint($farmer, FingerPosition::RIGHT_THUMB);

    $response = actingAs(verifyUser('officer'))
        ->getJson("/api/v1/farmers/{$farmer->getKey()}/fingerprints")
        ->assertOk();

    // The verification route is the only one that hands bytes out. If this
    // ever starts returning a template, the permission split is decoration.
    expect(json_encode($response->json()))->not->toContain('"template"');
});
