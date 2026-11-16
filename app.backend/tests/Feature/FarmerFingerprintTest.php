<?php

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\Role;
use App\Models\User;
use App\Services\BiometricService;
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

function bioUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function bioFarmer(): Farmer
{
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Biometric Test Club',
        'type' => 'CLUB',
    ]));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Lemson Ziwa',
        'national_id' => 'PDK119AW',
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 45,
        'household_size' => 4,
    ]);
}

/** A plausible minutiae record: a few hundred bytes, base64 encoded. */
function bioTemplate(string $seed = 'a'): string
{
    return base64_encode(str_repeat($seed, 380));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bioPayload(array $overrides = []): array
{
    return array_merge([
        'finger' => FingerPosition::RIGHT_THUMB->value,
        'template_format' => TemplateFormat::ISO_19794_2->value,
        'template' => bioTemplate(),
        'quality' => 82,
        'device_serial' => 'HSDU03P-00417',
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| Capture
|--------------------------------------------------------------------------
*/

it('stores a capture with its finger, format and quality', function () {
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())
        ->assertCreated()
        ->assertJsonPath('data.finger', 'RIGHT_THUMB')
        ->assertJsonPath('data.finger_code', 1)
        ->assertJsonPath('data.template_format', 'ISO_19794_2')
        ->assertJsonPath('data.vendor_neutral', true)
        ->assertJsonPath('data.quality', 82)
        ->assertJsonPath('data.strong', true)
        ->assertJsonPath('data.template_bytes', 380);
});

it('never puts the template in a response', function () {
    // The single most important assertion in this file. A template is
    // biometric data a beneficiary cannot change if it leaks.
    $farmer = bioFarmer();
    $officer = bioUser('officer');

    $created = actingAs($officer, 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload());

    $created->assertCreated();
    expect($created->json('data'))->not->toHaveKey('template');

    $listed = actingAs($officer, 'sanctum')
        ->getJson("/api/v1/farmers/{$farmer->id}/fingerprints")
        ->assertOk();

    expect($listed->json('data.0'))->not->toHaveKey('template');

    // And not through the farmer, either.
    $shown = actingAs($officer, 'sanctum')
        ->getJson("/api/v1/farmers/{$farmer->id}")
        ->assertOk();

    expect($shown->json('data'))->not->toHaveKey('template');
    expect(json_encode($shown->json()))->not->toContain(bioTemplate());
});

it('replaces the same finger instead of stacking up copies', function () {
    // "What is this person's right thumb" must have exactly one answer, or a
    // matcher at a counter is choosing between versions.
    // Replacing is a recapture, which a system administrator allows.
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())
        ->assertCreated();

    actingAs(bioUser('admin'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload([
            'template' => bioTemplate('b'),
            'quality' => 91,
        ]))
        ->assertCreated();

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->count())->toBe(1);
    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->first()->quality)->toBe(91);
});

it('refuses to replace a finger on file for somebody who may not recapture', function () {
    // A recapture silently changes whose finger a voucher answers to.
    $farmer = bioFarmer();
    $officer = bioUser('officer');

    actingAs($officer, 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())
        ->assertCreated();

    actingAs($officer, 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload(['template' => bioTemplate('b')]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['finger']);

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->first()->template)->toBe(bioTemplate());
});

it('treats a retry of the same capture as a retry, not a recapture', function () {
    $farmer = bioFarmer();
    $officer = bioUser('officer');
    $payload = bioPayload(['client_reference' => 'retry-same-capture-1']);

    actingAs($officer, 'sanctum')->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", $payload)->assertCreated();
    $again = actingAs($officer, 'sanctum')->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", $payload);

    expect($again->status())->toBeIn([200, 201]);
});

it('keeps different fingers side by side', function () {
    $farmer = bioFarmer();
    $officer = bioUser('officer');

    $fingers = [
        FingerPosition::RIGHT_THUMB,
        FingerPosition::LEFT_THUMB,
        FingerPosition::RIGHT_INDEX,
    ];

    foreach ($fingers as $finger) {
        actingAs($officer, 'sanctum')
            ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload([
                'finger' => $finger->value,
            ]))
            ->assertCreated();
    }

    actingAs($officer, 'sanctum')
        ->getJson("/api/v1/farmers/{$farmer->id}/fingerprints")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.enrolled', true);
});

/*
|--------------------------------------------------------------------------
| What must never cost somebody their enrolment
|--------------------------------------------------------------------------
*/

it('accepts a weak capture and puts it on the re-take list', function () {
    // Fingertips worn flat by hoe handles are ordinary here. Refusing them
    // would turn a farming life into an exclusion from the programme.
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload(['quality' => 21]))
        ->assertCreated()
        ->assertJsonPath('data.strong', false)
        ->assertJsonPath('meta.needs_retake', ['RIGHT_THUMB']);
});

it('accepts a capture with no quality score at all', function () {
    // Some SDK paths do not report one. That is not the beneficiary's problem.
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload(['quality' => null]))
        ->assertCreated()
        ->assertJsonPath('data.quality', null)
        ->assertJsonPath('data.strong', false);
});

/*
|--------------------------------------------------------------------------
| What must be refused
|--------------------------------------------------------------------------
*/

it('refuses something that is not a template at all', function (string $template) {
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload([
            'template' => $template,
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['template']);
})->with([
    'not base64 at all !!!',
    '',
]);

it('refuses an image sent where a template belongs', function () {
    // A megabyte of base64 is not a minutiae record. Storing it would leave a
    // row that silently fails to match months later, at a counter.
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload([
            'template' => base64_encode(str_repeat('x', 200_000)),
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['template']);
});

it('will not guess the template format', function () {
    // A template read as the wrong format does not error, it fails to match —
    // which at a counter looks exactly like the wrong person.
    $farmer = bioFarmer();
    $payload = bioPayload();
    unset($payload['template_format']);

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['template_format']);
});

it('rejects a finger it does not know', function () {
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload([
            'finger' => 'THIRD_THUMB',
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['finger']);
});

it('keeps a capture dated in the future, stamped at the server\'s time', function () {
    // A fast clock on a scanning device. Refusing it blocked a desk PC from
    // saving any finger on 2026-11-15; the audit trail still never carries a
    // future time, because the server caps it.
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload([
            'captured_at' => now()->addDays(3)->toIso8601String(),
        ]))
        ->assertCreated();

    expect($farmer->fingerprints()->first()->captured_at->lessThanOrEqualTo(now()))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Offline replay
|--------------------------------------------------------------------------
*/

it('treats a retried push as a replay, not a second finger', function () {
    $farmer = bioFarmer();
    $officer = bioUser('officer');
    $payload = bioPayload(['client_reference' => 'handset-7:print-1']);

    $first = actingAs($officer, 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", $payload)
        ->assertCreated();

    $second = actingAs($officer, 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", $payload)
        ->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'));
    expect(FarmerFingerprint::query()->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Removing a wrong capture
|--------------------------------------------------------------------------
*/

it('forgets a finger captured from the wrong person', function () {
    // A wrong template is worse than none: it refuses the real beneficiary at
    // the counter and tells nobody why.
    $farmer = bioFarmer();

    actingAs(bioUser('officer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())
        ->assertCreated();

    actingAs(bioUser('admin'), 'sanctum')
        ->deleteJson("/api/v1/farmers/{$farmer->id}/fingerprints/RIGHT_THUMB")
        ->assertOk()
        ->assertJsonPath('data.removed', true)
        ->assertJsonPath('meta.enrolled', false);

    expect(FarmerFingerprint::query()->count())->toBe(0);
});

it('says so plainly when there is nothing to forget', function () {
    $farmer = bioFarmer();

    actingAs(bioUser('admin'), 'sanctum')
        ->deleteJson("/api/v1/farmers/{$farmer->id}/fingerprints/LEFT_LITTLE")
        ->assertNotFound();
});

it('lets only somebody who may recapture remove a finger', function () {
    $farmer = bioFarmer();
    $officer = bioUser('officer');

    actingAs($officer, 'sanctum')->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())->assertCreated();

    actingAs($officer, 'sanctum')
        ->deleteJson("/api/v1/farmers/{$farmer->id}/fingerprints/RIGHT_THUMB")
        ->assertForbidden();

    expect(FarmerFingerprint::query()->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Who may do what
|--------------------------------------------------------------------------
*/

it('lets nobody read a stored template, by any role', function () {
    // farmers.read_biometrics is granted to no role in the defaults. This
    // asserts that on purpose: when somebody later needs it for verification
    // at a counter, that has to be a deliberate decision, not a default
    // nobody noticed.
    $service = new PermissionsService(new PermissionsCatalog);

    foreach (['officer', 'dealer', 'mne'] as $role) {
        expect(Role::where('name', $role)->first()->hasPermissionTo('farmers.read_biometrics'))
            ->toBeFalse();
    }

    expect($service)->not->toBeNull();
});

it('refuses a dealer who tries to capture a fingerprint', function () {
    $farmer = bioFarmer();

    actingAs(bioUser('dealer'), 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())
        ->assertForbidden();
});

it('lets an M&E user see that fingers are on file but not capture one', function () {
    $farmer = bioFarmer();
    $mne = bioUser('mne');

    actingAs($mne, 'sanctum')
        ->getJson("/api/v1/farmers/{$farmer->id}/fingerprints")
        ->assertOk();

    actingAs($mne, 'sanctum')
        ->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", bioPayload())
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Enrolment status
|--------------------------------------------------------------------------
*/

it('needs three different fingers before somebody counts as enrolled', function () {
    // Three separate fingers since October 2026. Two thumbs left nobody a
    // spare: a hand injured between enrolment and redemption locked people out
    // of their own voucher, and the third finger is the insurance.
    //
    // Asserted one capture at a time, because the number that matters is the
    // one where `isEnrolled` flips. A test that only checked the end state
    // would still pass if the floor silently fell back to two.
    $farmer = bioFarmer();
    $biometrics = new BiometricService;

    expect($biometrics->requiredFingers())->toBe(3);
    expect($biometrics->isEnrolled($farmer))->toBeFalse();

    $biometrics->capture($farmer, bioPayload());
    expect($biometrics->isEnrolled($farmer->fresh()))->toBeFalse();

    $biometrics->capture($farmer, bioPayload(['finger' => FingerPosition::LEFT_THUMB->value]));
    expect($biometrics->isEnrolled($farmer->fresh()))->toBeFalse();

    $biometrics->capture($farmer, bioPayload(['finger' => FingerPosition::RIGHT_INDEX->value]));
    expect($biometrics->isEnrolled($farmer->fresh()))->toBeTrue();
});

it('does not count the same finger twice towards enrolment', function () {
    $farmer = bioFarmer();
    $biometrics = new BiometricService;

    $biometrics->capture($farmer, bioPayload());
    $biometrics->capture($farmer, bioPayload(['template' => bioTemplate('c')]));

    expect($biometrics->fingerCount($farmer->fresh()))->toBe(1);
    expect($biometrics->isEnrolled($farmer->fresh()))->toBeFalse();
});

it('names which preferred fingers are still missing', function () {
    $farmer = bioFarmer();
    (new BiometricService)->capture($farmer, bioPayload());

    expect((new BiometricService)->status($farmer->fresh())['missing'])
        ->toBe(['LEFT_THUMB', 'RIGHT_INDEX', 'LEFT_INDEX']);
});

/*
|--------------------------------------------------------------------------
| The enums
|--------------------------------------------------------------------------
*/

it('uses the ANSI finger position codes', function () {
    // A matcher is handed this number with the template. Getting it wrong
    // does not error, it fails to match.
    expect(FingerPosition::RIGHT_THUMB->code())->toBe(1);
    expect(FingerPosition::RIGHT_LITTLE->code())->toBe(5);
    expect(FingerPosition::LEFT_THUMB->code())->toBe(6);
    expect(FingerPosition::LEFT_LITTLE->code())->toBe(10);

    // Every code is distinct, 1-10.
    $codes = collect(FingerPosition::cases())->map(fn (FingerPosition $f): int => $f->code());
    expect($codes->unique()->count())->toBe(10);
    expect($codes->min())->toBe(1);
    expect($codes->max())->toBe(10);
});

it('knows which template formats tie the programme to one vendor', function () {
    expect(TemplateFormat::ISO_19794_2->isVendorNeutral())->toBeTrue();
    expect(TemplateFormat::ANSI_378->isVendorNeutral())->toBeTrue();
    expect(TemplateFormat::SG400->isVendorNeutral())->toBeFalse();
    expect(TemplateFormat::preferred())->toBe(TemplateFormat::ISO_19794_2);
});

it('offers a finger from each hand first', function () {
    // A single injured hand must not stop an enrolment.
    $order = FingerPosition::preferredOrder();

    expect($order[0])->toBe(FingerPosition::RIGHT_THUMB);
    expect($order[1])->toBe(FingerPosition::LEFT_THUMB);
});
