<?php

use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\OutboxMessage;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $this->group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
        'max_members' => 100,
    ]));

    // A run refuses an unvalidated group outright, so the shared fixture is a
    // cleared one. The refusal has its own tests at the bottom of this file.
    $this->group->forceFill([
        'validation_status' => 'VALIDATED',
        'validated_at' => now(),
    ])->save();

    $this->package = (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => 'Starter Pack',
        'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);
});

function bulkActor(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function member(Group $group, string $name, string $status = 'VALIDATED'): Farmer
{
    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => $name,
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888'.random_int(100000, 999999),
        'gender' => 'F',
        'age' => 33,
        'household_size' => 4,
        'validation_status' => $status,
    ]);
}

function allocateToGroup(Group $group, Package $package, ?User $actor = null): TestResponse
{
    return actingAs($actor ?? bulkActor(), 'sanctum')->postJson('/api/v1/vouchers/bulk', [
        'group_id' => $group->id,
        'package_id' => $package->id,
    ]);
}

it('issues a voucher to every eligible member in one call', function () {
    foreach (['Ellen Nkhoma', 'Foster Kaunda', 'Grace Banda'] as $name) {
        member($this->group, $name);
    }

    $response = allocateToGroup($this->group, $this->package)->assertOk();

    expect($response->json('data.members'))->toBe(3)
        ->and($response->json('data.issued'))->toBe(3)
        ->and($response->json('data.skipped'))->toBe(0)
        ->and(Voucher::count())->toBe(3);

    // Every code is distinct — a shared code would let one redemption burn
    // somebody else's entitlement.
    expect(collect($response->json('data.vouchers'))->pluck('voucher_code')->unique())
        ->toHaveCount(3);
});

it('skips members it cannot serve and says why, for each one', function () {
    // A real group has unvalidated members in it. All-or-nothing would let one
    // of them block the other two.
    $ready = member($this->group, 'Ellen Nkhoma');
    $pending = member($this->group, 'Foster Kaunda', 'PENDING');
    $rejected = member($this->group, 'Grace Banda', 'REJECTED');

    $response = allocateToGroup($this->group, $this->package)->assertOk();

    expect($response->json('data.issued'))->toBe(1)
        ->and($response->json('data.skipped'))->toBe(2)
        ->and(Voucher::count())->toBe(1)
        ->and(Voucher::sole()->farmer_id)->toBe($ready->id);

    $skipped = collect($response->json('data.skipped_details'))->keyBy('farmer_id');
    expect($skipped->keys()->sort()->values()->all())
        ->toBe(collect([$pending->id, $rejected->id])->sort()->values()->all())
        ->and($skipped[$pending->id]['reason'])->toContain('validated')
        ->and($skipped[$pending->id]['farmer_name'])->toBe('Foster Kaunda');
});

it('skips a member who already holds the entitlement', function () {
    $served = member($this->group, 'Ellen Nkhoma');
    $waiting = member($this->group, 'Foster Kaunda');

    app(VoucherService::class)->allocate([
        'farmer_id' => $served->id,
        'package_id' => $this->package->id,
    ]);

    $response = allocateToGroup($this->group, $this->package)->assertOk();

    expect($response->json('data.issued'))->toBe(1)
        ->and($response->json('data.skipped'))->toBe(1)
        ->and($response->json('data.skipped_details.0.farmer_id'))->toBe($served->id)
        ->and($response->json('data.skipped_details.0.reason'))->toContain('Already holds')
        ->and(Voucher::where('farmer_id', $waiting->id)->count())->toBe(1);
});

it('is safe to run twice', function () {
    // The intended way to finish the job after the skipped members have been
    // validated. A second run must not double-issue to anyone.
    member($this->group, 'Ellen Nkhoma');
    member($this->group, 'Foster Kaunda');

    allocateToGroup($this->group, $this->package)->assertOk();
    $second = allocateToGroup($this->group, $this->package)->assertOk();

    expect($second->json('data.issued'))->toBe(0)
        ->and($second->json('data.skipped'))->toBe(2)
        ->and(Voucher::count())->toBe(2);
});

it('sends each farmer their own voucher code, one message each', function () {
    // The whole point of a voucher SMS is the code in it, and every farmer's
    // code is different — so a group allocation is N messages, not one.
    $members = collect(['Ellen Nkhoma', 'Foster Kaunda', 'Grace Banda'])
        ->map(fn (string $name) => member($this->group, $name));

    allocateToGroup($this->group, $this->package)->assertOk();

    $queued = OutboxMessage::query()->where('template_code', 'VOUCHER_ISSUED')->get();
    expect($queued)->toHaveCount(3);

    // Each message carries the code of the voucher it belongs to, and no two
    // farmers were told the same one.
    $codes = Voucher::query()->pluck('voucher_code', 'id');
    foreach ($queued as $message) {
        expect($message->variables['voucher_code'])->toBe($codes[$message->correlation_id]);
    }
    expect($queued->pluck('recipient')->unique())->toHaveCount(3)
        ->and($members)->toHaveCount(3);
});

it('reports an empty group without failing', function () {
    $response = allocateToGroup($this->group, $this->package)->assertOk();

    expect($response->json('data.members'))->toBe(0)
        ->and($response->json('data.issued'))->toBe(0)
        ->and($response->json('data.skipped'))->toBe(0)
        ->and($response->json('data.vouchers'))->toBe([]);
});

it('is closed to roles that cannot allocate', function () {
    member($this->group, 'Ellen Nkhoma');

    foreach (['officer', 'mne'] as $role) {
        allocateToGroup($this->group, $this->package, bulkActor($role))->assertForbidden();
    }

    expect(Voucher::count())->toBe(0);
});

it('validates the group and package it was given', function () {
    actingAs(bulkActor(), 'sanctum')
        ->postJson('/api/v1/vouchers/bulk', [
            'group_id' => fake()->uuid(),
            'package_id' => $this->package->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('group_id');
});

it('records the group allocation as one deliberate act in the audit trail', function () {
    member($this->group, 'Ellen Nkhoma');
    member($this->group, 'Foster Kaunda', 'PENDING');

    $actor = bulkActor();
    allocateToGroup($this->group, $this->package, $actor)->assertOk();

    $event = AuditEvent::query()->where('action', 'voucher.group_allocated')->sole();

    expect($event->meta['issued'])->toBe(1)
        ->and($event->meta['skipped'])->toBe(1)
        ->and($event->meta['members'])->toBe(2)
        ->and($event->meta['package_type'])->toBe('FERTILIZER');
});

it('refuses a run against a group nobody has validated', function () {
    // Validation is the step where somebody confirms this membership actually
    // exists. Issuing against an unchecked roster is how a group of names
    // invented at a desk turns into a stack of real vouchers.
    $this->group->forceFill(['validation_status' => 'PENDING', 'validated_at' => null])->save();
    member($this->group, 'Ellen Nkhoma');

    allocateToGroup($this->group, $this->package)
        ->assertStatus(422)
        ->assertJsonValidationErrors('group_id');

    expect(Voucher::count())->toBe(0)
        ->and(OutboxMessage::count())->toBe(0);
});

it('refuses a run against a suspended group', function () {
    $this->group->forceFill(['status' => 'SUSPENDED'])->save();
    member($this->group, 'Ellen Nkhoma');

    allocateToGroup($this->group, $this->package)
        ->assertStatus(422)
        ->assertJsonValidationErrors('group_id');

    expect(Voucher::count())->toBe(0);
});

it('names validation as the thing to fix, not just "invalid"', function () {
    // The officer can go and validate the group. They cannot act on "the given
    // data was invalid", which is what they would get without this message.
    $this->group->forceFill(['validation_status' => 'PENDING'])->save();

    $response = allocateToGroup($this->group, $this->package)->assertStatus(422);

    expect($response->json('errors.group_id.0'))->toContain('validated');
});

it('refuses at the service too, not only at the request', function () {
    // A command or a future endpoint calling the service directly must not be
    // able to sidestep the gate.
    $this->group->forceFill(['validation_status' => 'PENDING'])->save();
    member($this->group, 'Ellen Nkhoma');

    expect(fn () => app(VoucherService::class)->allocateToGroup($this->group, $this->package))
        ->toThrow(ValidationException::class);

    expect(Voucher::count())->toBe(0);
});
