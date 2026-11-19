<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function farmerActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedGroup(array $overrides = []): Group
{
    return (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function farmerPayload(string $groupId, array $overrides = []): array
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

it('lets an officer list farmers', function () {
    actingAs(farmerActor('officer'), 'sanctum')
        ->getJson('/api/v1/farmers')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('lets an officer create a farmer with an auto-generated code', function () {
    $group = seedGroup();

    $response = actingAs(farmerActor('officer'), 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id));

    $response->assertCreated()
        ->assertJsonPath('data.full_name', 'John Phiri')
        ->assertJsonPath('data.validation_status', 'PENDING');

    expect($response->json('data.farmer_code'))->toStartWith('F-');
});

it('rejects a duplicate national id', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');

    actingAs($admin, 'sanctum')->postJson('/api/v1/farmers', farmerPayload($group->id))->assertCreated();

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, ['full_name' => 'Other']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['national_id']);
});

it('accepts only an eight-character alphanumeric national ID', function () {
    // The NRB format: eight characters, letters and digits. Anything else is
    // a typo the console and the handset should both catch before it becomes
    // a beneficiary nobody can match to a real card.
    $group = seedGroup();
    $admin = farmerActor('admin');

    foreach (['', 'AB12CD3', 'AB12CD345', 'AB12-D34', 'AB12 D34'] as $bad) {
        actingAs($admin, 'sanctum')
            ->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => $bad]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['national_id']);
    }

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => 'AB12CD34']))
        ->assertCreated();
});

it('stores the national ID upper-cased so case cannot make two of one person', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');

    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => 'ab12cd34']))
        ->assertCreated()
        ->json('data');

    expect($created['national_id'])->toBe('AB12CD34');

    // The same card typed in the other case is the same farmer, and is refused.
    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, [
            'national_id' => 'AB12cd34',
            'full_name' => 'Somebody Else',
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['national_id']);
});

it('enforces group capacity', function () {
    $group = seedGroup(['max_members' => 2]);
    $admin = farmerActor('admin');

    actingAs($admin, 'sanctum')->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => 'AA000001']))->assertCreated();
    actingAs($admin, 'sanctum')->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => 'AA000002']))->assertCreated();
    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => 'AA000003']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['group_id']);
});

it('takes any number of members in a group with no limit', function () {
    // PMU, November 2026: group size is open.
    $group = seedGroup();
    $admin = farmerActor('admin');

    expect($group->max_members)->toBeNull();
    foreach (range(1, 30) as $i) {
        actingAs($admin, 'sanctum')
            ->postJson('/api/v1/farmers', farmerPayload($group->id, [
                'national_id' => sprintf('AB%06d', $i),
                'phone' => sprintf('0888%06d', $i),
            ]))
            ->assertCreated();
    }
    expect($group->farmers()->count())->toBe(30);
});

it('lets an admin update a farmer', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');
    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id))
        ->json('data');

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/farmers/{$created['id']}", farmerPayload($group->id, ['full_name' => 'Renamed']))
        ->assertOk()
        ->assertJsonPath('data.full_name', 'Renamed');
});

it('rejects assigning the same office role to two members of the same group', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, [
            'national_id' => 'CH000001',
            'full_name' => 'Mary Chair',
            'office_role' => 'CHAIRPERSON',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.office_role', 'CHAIRPERSON');

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id, [
            'national_id' => 'CH000002',
            'full_name' => 'James Wannabe',
            'office_role' => 'CHAIRPERSON',
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['office_role']);
});

it('lets the same role exist in different groups', function () {
    $a = seedGroup();
    $b = seedGroup(['name' => 'Other Club']);
    $admin = farmerActor('admin');

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($a->id, [
            'national_id' => 'CH00000A',
            'office_role' => 'CHAIRPERSON',
        ]))
        ->assertCreated();

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($b->id, [
            'national_id' => 'CH00000B',
            'office_role' => 'CHAIRPERSON',
        ]))
        ->assertCreated();
});

it('lets an admin delete a farmer', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');
    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id))
        ->json('data');

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/farmers/{$created['id']}")
        ->assertNoContent();

    expect(Farmer::find($created['id']))->toBeNull();
});

it('forbids dealers from listing farmers (no farmers.view)', function () {
    actingAs(farmerActor('dealer'), 'sanctum')->getJson('/api/v1/farmers')->assertForbidden();
});

it('lets M&E read farmers (oversight) but not modify them', function () {
    $group = seedGroup();
    $mne = farmerActor('mne');

    actingAs($mne, 'sanctum')->getJson('/api/v1/farmers')->assertOk();

    actingAs($mne, 'sanctum')
        ->postJson('/api/v1/farmers', farmerPayload($group->id))
        ->assertForbidden();
});

it('rejects unauthenticated access', function () {
    getJson('/api/v1/farmers')->assertUnauthorized();
});

it('bulk validates many farmers in one call', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');
    $ids = [];
    foreach (['BV000001', 'BV000002', 'BV000003'] as $nid) {
        $ids[] = actingAs($admin, 'sanctum')
            ->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => $nid, 'full_name' => $nid]))
            ->json('data.id');
    }

    $response = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers/bulk/validation', [
            'farmer_ids' => $ids,
            'status' => 'VALIDATED',
            'note' => 'community day batch',
        ])
        ->assertOk();

    expect($response->json('data.updated'))->toBe(3);
    foreach ($ids as $id) {
        expect(Farmer::find($id)->validation_status)->toBe('VALIDATED');
    }
});

it('paginates the farmer index and returns meta', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');
    foreach (range(1, 8) as $i) {
        actingAs($admin, 'sanctum')->postJson('/api/v1/farmers', farmerPayload($group->id, [
            'national_id' => sprintf('PG%06d', $i),
            'full_name' => "Farmer {$i}",
        ]));
    }

    $response = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/farmers?per_page=5&page=1')
        ->assertOk();

    expect(count($response->json('data')))->toBe(5);
    expect($response->json('meta.total'))->toBe(8);
    expect($response->json('meta.last_page'))->toBe(2);

    $page2 = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/farmers?per_page=5&page=2')
        ->assertOk();
    expect(count($page2->json('data')))->toBe(3);
});

it('filters the farmer index by validation status and search', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/farmers', farmerPayload($group->id, [
        'national_id' => 'VA000001', 'full_name' => 'Alice Validated', 'validation_status' => 'VALIDATED',
    ]));
    actingAs($admin, 'sanctum')->postJson('/api/v1/farmers', farmerPayload($group->id, [
        'national_id' => 'PE000001', 'full_name' => 'Bob Pending',
    ]));

    $response = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/farmers?validation_status=VALIDATED')
        ->assertOk();
    expect(count($response->json('data')))->toBe(1);
    expect($response->json('data.0.full_name'))->toBe('Alice Validated');

    $search = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/farmers?search=Bob')
        ->assertOk();
    expect(count($search->json('data')))->toBe(1);
    expect($search->json('data.0.full_name'))->toBe('Bob Pending');
});

it('bulk deletes many farmers in one call', function () {
    $group = seedGroup();
    $admin = farmerActor('admin');
    $ids = [];
    foreach (['BD000001', 'BD000002'] as $nid) {
        $ids[] = actingAs($admin, 'sanctum')
            ->postJson('/api/v1/farmers', farmerPayload($group->id, ['national_id' => $nid, 'full_name' => $nid]))
            ->json('data.id');
    }

    $response = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/farmers/bulk/delete', ['farmer_ids' => $ids])
        ->assertOk();

    expect($response->json('data.deleted'))->toBe(2);
    foreach ($ids as $id) {
        expect(Farmer::find($id))->toBeNull();
    }
});
