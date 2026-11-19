<?php

use App\Enums\PhoneOwnership;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Services\Sms\NotificationDispatcher;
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

/*
 * Local helpers rather than the ones in FarmerManagementTest. Functions
 * declared inside a test file only exist once that file has been loaded, so
 * borrowing them makes this file depend on the order Pest happens to run in.
 */

function phoneOfficer(): User
{
    $user = User::factory()->create();
    $user->assignRole('officer');

    return $user;
}

function phoneGroup(): Group
{
    return (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Phone Test Club',
        'type' => 'CLUB',
    ]));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function phonePayload(string $groupId, array $overrides = []): array
{
    return array_merge([
        'group_id' => $groupId,
        'full_name' => 'John Phiri',
        'national_id' => 'ZX12CV34',
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| The rule itself
|--------------------------------------------------------------------------
|
| These are the cases field staff actually produce. The reason they are
| tested at this level rather than only through the API is that the same
| rule now runs at capture AND at send time, and a disagreement between the
| two is invisible until a voucher never arrives.
*/

it('normalises every shape a field officer types', function (string $typed) {
    expect(PhoneNumber::normalise($typed))->toBe('+265888123456');
})->with([
    '0888123456',
    '0888 123 456',
    '+265888123456',
    '265888123456',
    '+265 888-123-456',
    '888123456',
    '  0888123456  ',
]);

it('refuses a number that would be billed and then dropped by the carrier', function (?string $typed) {
    expect(PhoneNumber::normalise($typed))->toBeNull();
    expect(PhoneNumber::matches($typed))->toBeFalse();
})->with([
    // A digit lost while typing.
    '088812345',
    // Two numbers run together in one field.
    '08881234560888123457',
    'not a phone',
    '',
    null,
]);

it('reads a stored number back the way the officer typed it', function () {
    // The officer has to check the screen against a handset. +265888123456 is
    // not the string printed on anybody's SIM card holder.
    expect(PhoneNumber::forHumans('+265888123456'))->toBe('0888 123 456');
});

it('hands back an unusable number untouched rather than half-formatting it', function () {
    // These are the rows on the cleaning worklist. A partly tidied number is
    // harder to compare against a handset than the raw one.
    expect(PhoneNumber::forHumans('088812345'))->toBe('088812345');
    expect(PhoneNumber::forHumans(null))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Capture
|--------------------------------------------------------------------------
*/

it('stores one spelling, whatever was typed', function () {
    $group = phoneGroup();

    actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, ['phone' => '0888 123 456']))
        ->assertCreated()
        ->assertJsonPath('data.phone', '+265888123456');

    // One handset is one row. Without this, the same person captured twice
    // with different punctuation is two beneficiaries.
    expect(Farmer::query()->where('phone', '+265888123456')->count())->toBe(1);
});

it('refuses a mistyped number while the officer can still read the handset', function () {
    $group = phoneGroup();

    actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, ['phone' => '088812345']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['phone']);
});

it('treats a number given without comment as the beneficiary\'s own', function () {
    $group = phoneGroup();

    actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id))
        ->assertCreated()
        ->assertJsonPath('data.phone_belongs_to', PhoneOwnership::SELF->value)
        ->assertJsonPath('data.phone_reaches_beneficiary', true);
});

it('registers a beneficiary who has no phone of their own', function () {
    // The whole point of the change. Before this they could not be registered
    // at all, which is not a data problem — it is a beneficiary excluded from
    // the programme by a form.
    $group = phoneGroup();

    actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, [
            'phone' => '0888123456',
            'phone_belongs_to' => PhoneOwnership::GROUP_LEADER->value,
            'phone_owner_name' => 'Esther Nkhoma',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.phone_belongs_to', 'GROUP_LEADER')
        ->assertJsonPath('data.phone_owner_name', 'Esther Nkhoma')
        // The flag that decides who must appear on the printed FO sheet: a
        // borrowed phone cannot be relied on to have passed the code along.
        ->assertJsonPath('data.phone_reaches_beneficiary', false);
});

it('will not accept a borrowed phone with nobody named against it', function () {
    $group = phoneGroup();

    actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, [
            'phone_belongs_to' => PhoneOwnership::RELATIVE->value,
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['phone_owner_name']);
});

it('rejects an ownership it does not know', function () {
    $group = phoneGroup();

    actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, [
            'phone_belongs_to' => 'HUSBAND',
            'phone_owner_name' => 'Someone',
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['phone_belongs_to']);
});

/*
|--------------------------------------------------------------------------
| The worklist flag
|--------------------------------------------------------------------------
*/

it('marks a legacy number that cannot be used', function () {
    // Written straight through the service, the way the migration leaves the
    // rows it could not normalise.
    $group = phoneGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Legacy Row',
        'national_id' => 'QQ11WW22',
        'phone' => '088812345',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 3,
    ]);

    expect($farmer->phone_well_formed)->toBeFalse();
});

it('clears the flag when the number is corrected', function () {
    $group = phoneGroup();
    $service = new FarmerService;

    $farmer = $service->create([
        'group_id' => $group->id,
        'full_name' => 'Legacy Row',
        'national_id' => 'QQ11WW22',
        'phone' => '088812345',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 3,
    ]);

    // An officer goes back and asks. The row has to leave the worklist, or it
    // is chased forever.
    $fixed = $service->update($farmer, ['phone' => '+265888123456']);

    expect($fixed->phone_well_formed)->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Sending
|--------------------------------------------------------------------------
*/

it('addresses a message with the same rule that validated it', function () {
    // There used to be two copies of this logic, one at capture and one at
    // send. This asserts there is now one.
    $dispatcher = app(NotificationDispatcher::class);

    expect($dispatcher->normalize('0888 123 456'))->toBe(PhoneNumber::normalise('0888 123 456'));
    expect($dispatcher->normalize('088812345'))->toBeNull();
});

it('keeps a borrowed phone borrowed when an edit does not name the ownership', function () {
    // The bug this guards: filling in SELF when the field is absent turns
    // somebody else's handset into the beneficiary's own, which is the one
    // fact the column exists to record.
    //
    // The update endpoint is a full replace, so the payload below is complete
    // apart from phone_belongs_to — which is how a console build that predates
    // the field would send it.
    $group = phoneGroup();

    $created = actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, [
            'phone_belongs_to' => PhoneOwnership::RELATIVE->value,
            'phone_owner_name' => 'Grace Phiri',
        ]))
        ->assertCreated();

    $id = $created->json('data.id');

    $payload = phonePayload($group->id, [
        'age' => 35,
        'phone_owner_name' => 'Grace Phiri',
    ]);
    unset($payload['phone_belongs_to']);

    actingAs(farmerAdmin(), 'sanctum')
        ->putJson("/api/v1/farmers/{$id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.phone_belongs_to', 'RELATIVE')
        ->assertJsonPath('data.age', 35);
});

function farmerAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

it('lets the console edit a farmer on a borrowed phone without resending the owner', function () {
    // 2026-11-19, live: the console's edit form sends neither ownership
    // field, so changing a wrong phone number on any of 1,232 farmers on a
    // borrowed phone failed "phone owner name is required".
    $group = phoneGroup();

    $id = actingAs(phoneOfficer(), 'sanctum')
        ->postJson('/api/v1/farmers', phonePayload($group->id, [
            'phone_belongs_to' => PhoneOwnership::RELATIVE->value,
            'phone_owner_name' => 'Grace Phiri',
        ]))
        ->assertCreated()
        ->json('data.id');

    $payload = phonePayload($group->id, ['phone' => '0999123456']);
    unset($payload['phone_belongs_to'], $payload['phone_owner_name']);

    actingAs(farmerAdmin(), 'sanctum')
        ->putJson("/api/v1/farmers/{$id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.phone_belongs_to', 'RELATIVE')
        ->assertJsonPath('data.phone_owner_name', 'Grace Phiri');

    expect(Farmer::find($id)->phone)->toEndWith('999123456');
});
