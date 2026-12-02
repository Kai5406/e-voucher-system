<?php

use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\LoginChallenge;
use App\Models\MessageTemplate;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\TenantService;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

/**
 * Offices (2026-11-19): IFAD and ILSA in one database. Nothing one office
 * holds may be seen, changed or referred to by the other.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function tenIlsa(): Tenant
{
    return Tenant::query()->where('code', 'ilsa')->first()
        ?? app(TenantService::class)->create('ilsa', 'ILSA');
}

function tenUser(string $tenantId, string $role = 'officer'): User
{
    return Tenancy::runAs($tenantId, function () use ($role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    });
}

function tenFarmer(string $tenantId, string $nid = 'PDK119AW', string $name = 'Lemson Ziwa'): Farmer
{
    return Tenancy::runAs($tenantId, function () use ($nid, $name): Farmer {
        static $n = 0;
        $n++;
        $group = (new GroupService)->create(array_merge(testLocation(), ['name' => 'Office Club '.$n, 'type' => 'CLUB']));

        return (new FarmerService)->create([
            'group_id' => $group->id,
            'full_name' => $name,
            'national_id' => $nid,
            'phone' => '0888123456',
            'gender' => 'M',
            'age' => 45,
            'household_size' => 4,
        ]);
    });
}

it('labels the rows an office makes, and shows each office only its own', function () {
    $ifad = tenFarmer(Tenant::FOUNDING_ID, 'IFAD0001', 'Ifad Person');
    $ilsa = tenFarmer(tenIlsa()->id, 'ILSA0001', 'Ilsa Person');

    expect($ifad->tenant_id)->toBe(Tenant::FOUNDING_ID)
        ->and($ilsa->tenant_id)->toBe(tenIlsa()->id);

    Tenancy::runAs(Tenant::FOUNDING_ID, function () use ($ilsa) {
        expect(Farmer::query()->pluck('full_name')->all())->toBe(['Ifad Person'])
            ->and(Farmer::query()->find($ilsa->id))->toBeNull()
            ->and(Group::query()->count())->toBe(1);
    });

    Tenancy::runAs(tenIlsa()->id, function () {
        expect(Farmer::query()->pluck('full_name')->all())->toBe(['Ilsa Person']);
    });
});

it('lets one person be a farmer in both offices', function () {
    tenFarmer(Tenant::FOUNDING_ID, 'SAME0001');
    tenFarmer(tenIlsa()->id, 'SAME0001');

    expect(Farmer::query()->withoutGlobalScopes()->where('national_id', 'SAME0001')->count())->toBe(2);
});

it('refuses to write an office row when no office is chosen', function () {
    Tenancy::forget();

    expect(fn () => (new GroupService)->create(array_merge(testLocation(), ['name' => 'Nobody Club', 'type' => 'CLUB'])))
        ->toThrow(RuntimeException::class, 'No office is chosen');
});

it('lists only the signed-in office, and will not open the other office by id', function () {
    $ifadFarmer = tenFarmer(Tenant::FOUNDING_ID, 'IFAD0002', 'Ifad Person');
    tenFarmer(tenIlsa()->id, 'ILSA0002', 'Ilsa Person');
    $ilsaOfficer = tenUser(tenIlsa()->id);

    actingAs($ilsaOfficer)->getJson('/api/v1/farmers')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.full_name', 'Ilsa Person');

    actingAs($ilsaOfficer)->getJson("/api/v1/farmers/{$ifadFarmer->id}")->assertNotFound();
});

it('will not let one office put a farmer into the other office\'s group', function () {
    $ifadGroup = tenFarmer(Tenant::FOUNDING_ID, 'IFAD0003')->group;
    $ilsaOfficer = tenUser(tenIlsa()->id);

    actingAs($ilsaOfficer)->postJson('/api/v1/farmers', array_merge(testFarmerLocation(), [
        'group_id' => $ifadGroup->id,
        'full_name' => 'Cross Office',
        'national_id' => 'CROSS001',
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 30,
        'household_size' => 3,
    ]))->assertUnprocessable()->assertJsonValidationErrors('group_id');
});

it('checks a National ID as unique inside the office only', function () {
    tenFarmer(Tenant::FOUNDING_ID, 'UNIQ0001');
    // The group id, not the relation: read as IFAD, the ILSA group is hidden.
    $ilsaGroupId = tenFarmer(tenIlsa()->id, 'OTHER001')->group_id;
    $ilsaOfficer = tenUser(tenIlsa()->id);

    actingAs($ilsaOfficer)->postJson('/api/v1/farmers', array_merge(testFarmerLocation(), [
        'group_id' => $ilsaGroupId,
        'full_name' => 'Same Person',
        'national_id' => 'UNIQ0001',
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 30,
        'household_size' => 3,
    ]))->assertCreated();
});

it('puts the office on the sign-in, and follows it after', function () {
    $officer = tenUser(tenIlsa()->id);
    $token = signIn($officer);

    $row = $officer->tokens()->first();
    expect($row->tenant_id)->toBe(tenIlsa()->id);

    tenFarmer(tenIlsa()->id, 'ILSA0004', 'Ilsa Person');
    tenFarmer(Tenant::FOUNDING_ID, 'IFAD0004', 'Ifad Person');

    $this->withToken($token)->getJson('/api/v1/farmers')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.full_name', 'Ilsa Person');
});

it('files a sign-in in the office of a person who works in one', function () {
    $officer = tenUser(tenIlsa()->id);
    Tenancy::forget();
    signIn($officer);

    $row = AuditEvent::query()->where('action', 'auth.login_succeeded')->where('actor_id', $officer->id)->first();
    expect($row->tenant_id)->toBe(tenIlsa()->id);
});

it('keeps an old sign-in with no office working for a person in one office', function () {
    $officer = tenUser(Tenant::FOUNDING_ID);
    $token = $officer->createToken('api')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
});

it('asks a person in two offices to choose when the sign-in has none', function () {
    $officer = tenUser(Tenant::FOUNDING_ID);
    $officer->tenants()->attach(tenIlsa()->id);
    $token = $officer->createToken('api')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertStatus(409)
        ->assertJsonPath('code', 'choose_office');
});

it('locks a person out of an office at once when they are removed from it', function () {
    $officer = tenUser(tenIlsa()->id);
    $token = signIn($officer);
    $officer->tenants()->detach(tenIlsa()->id);

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'office_removed');
});

it('shows an office only its own people, and opens no one else by id', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $ifadOfficer = tenUser(Tenant::FOUNDING_ID);

    $emails = collect(actingAs($ilsaAdmin)->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('email');
    expect($emails)->toContain($ilsaAdmin->email)->not->toContain($ifadOfficer->email);

    actingAs($ilsaAdmin)->getJson("/api/v1/users/{$ifadOfficer->id}")->assertNotFound();
    actingAs($ilsaAdmin)->deleteJson("/api/v1/users/{$ifadOfficer->id}")->assertNotFound();
    expect(User::query()->find($ifadOfficer->id))->not->toBeNull();
});

it('only takes a person in two offices out of this one, never deletes them', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $both = tenUser(Tenant::FOUNDING_ID);
    $both->tenants()->attach(tenIlsa()->id);

    actingAs($ilsaAdmin)->deleteJson("/api/v1/users/{$both->id}")->assertNoContent();

    expect(User::query()->find($both->id))->not->toBeNull()
        ->and($both->tenants()->pluck('tenants.id')->all())->toBe([Tenant::FOUNDING_ID]);
});

it('filters raw report queries by office', function () {
    tenFarmer(Tenant::FOUNDING_ID, 'IFAD0005');
    tenFarmer(tenIlsa()->id, 'ILSA0005');
    tenFarmer(tenIlsa()->id, 'ILSA0006');

    expect(Tenancy::runAs(tenIlsa()->id, fn () => Tenancy::table('farmers')->count()))->toBe(2)
        ->and(Tenancy::runAs(Tenant::FOUNDING_ID, fn () => Tenancy::table('farmers')->count()))->toBe(1);
});

it('keeps each office\'s settings apart, cache included', function () {
    Cache::flush();
    $settings = app(SettingsService::class);

    Tenancy::runAs(Tenant::FOUNDING_ID, fn () => $settings->set(SettingsService::REDEMPTION_PIN_REQUIRED, '1', null));

    expect(Tenancy::runAs(Tenant::FOUNDING_ID, fn () => $settings->get(SettingsService::REDEMPTION_PIN_REQUIRED)))->toBe('1')
        ->and(Tenancy::runAs(tenIlsa()->id, fn () => $settings->get(SettingsService::REDEMPTION_PIN_REQUIRED)))->toBeNull();
});

it('runs a queued job in the office that queued it', function () {
    config(['queue.default' => 'database']);
    TenProbeJob::$seen = 'not run';

    Tenancy::runAs(tenIlsa()->id, fn () => Queue::push(new TenProbeJob));
    Tenancy::forget();

    Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

    expect(TenProbeJob::$seen)->toBe(tenIlsa()->id)
        ->and(Tenancy::id())->toBeNull();
});

it('makes the SMS templates for every office when no office is set', function () {
    tenIlsa();
    Tenancy::forget();

    Artisan::call('sms:sync-templates');

    $count = fn (string $id) => Tenancy::runAs($id, fn () => MessageTemplate::query()->count());
    expect($count(tenIlsa()->id))->toBeGreaterThan(0)
        ->and($count(tenIlsa()->id))->toBe($count(Tenant::FOUNDING_ID));
});

class TenProbeJob implements ShouldQueue
{
    use Queueable;

    public static ?string $seen = null;

    public function handle(): void
    {
        self::$seen = Tenancy::id();
    }
}

// ── Roles per office, and choosing the office ───────────────────────────────

it('opens an office with its own roles and SMS wording', function () {
    $ilsa = tenIlsa();

    $names = Tenancy::runAs($ilsa->id, fn () => Role::query()->inCurrentOffice()->pluck('name')->sort()->values()->all());
    expect($names)->toContain('admin', 'officer')
        ->and(Tenancy::runAs($ilsa->id, fn () => MessageTemplate::query()->count()))->toBeGreaterThan(0);

    $ifadOfficer = Tenancy::runAs(Tenant::FOUNDING_ID, fn () => Role::query()->inCurrentOffice()->where('name', 'officer')->value('id'));
    $ilsaOfficer = Tenancy::runAs($ilsa->id, fn () => Role::query()->inCurrentOffice()->where('name', 'officer')->value('id'));
    expect($ilsaOfficer)->not->toBe($ifadOfficer);
});

it('makes an admin of one office nobody special in the other', function () {
    $person = tenUser(Tenant::FOUNDING_ID, 'officer');
    app(TenantService::class)->addUser(tenIlsa(), $person, ['admin']);

    Tenancy::runAs(tenIlsa()->id, fn () => expect($person->fresh()->hasRole('admin'))->toBeTrue());
    Tenancy::runAs(Tenant::FOUNDING_ID, function () use ($person) {
        $fresh = $person->fresh();
        expect($fresh->hasRole('admin'))->toBeFalse()
            ->and($fresh->hasRole('officer'))->toBeTrue()
            ->and($fresh->can('users.update'))->toBeFalse();
    });
});

it('changes a role\'s permissions in one office only', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $ilsaOfficerRole = Tenancy::runAs(tenIlsa()->id, fn () => Role::query()->inCurrentOffice()->where('name', 'officer')->first());

    actingAs($ilsaAdmin)->postJson("/api/v1/roles/{$ilsaOfficerRole->id}/permissions/toggle", [
        'permission' => 'users.update',
        'granted' => true,
    ])->assertOk();

    $grants = fn (string $office) => Tenancy::runAs($office, fn () => Role::query()->inCurrentOffice()->where('name', 'officer')->first()->hasPermissionTo('users.update'));
    expect($grants(tenIlsa()->id))->toBeTrue()
        ->and($grants(Tenant::FOUNDING_ID))->toBeFalse();
});

it('shows an office only its own roles, and opens no other office\'s role', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $ifadRole = Tenancy::runAs(Tenant::FOUNDING_ID, fn () => Role::query()->inCurrentOffice()->where('name', 'officer')->first());

    $ids = collect(actingAs($ilsaAdmin)->getJson('/api/v1/permissions/matrix')->assertOk()->json('data.roles'))->pluck('id');
    expect($ids)->not->toContain($ifadRole->id);

    actingAs($ilsaAdmin)->deleteJson("/api/v1/roles/{$ifadRole->id}")->assertNotFound();
});

it('signs a person in two offices in with no office, then lets them choose', function () {
    $person = tenUser(Tenant::FOUNDING_ID, 'officer');
    app(TenantService::class)->addUser(tenIlsa(), $person, ['admin']);
    Tenancy::forget();

    $login = test()->postJson('/api/v1/auth/login', ['email' => $person->email, 'password' => 'password']);
    $challenge = LoginChallenge::findOrFail($login->json('challenge.id'));
    $challenge->code_hash = Hash::make('123456');
    $challenge->save();
    $signedIn = test()->postJson('/api/v1/auth/login/verify', ['challenge_id' => $challenge->id, 'code' => '123456'])->assertOk();

    $signedIn->assertJsonPath('data.office', null)
        ->assertJsonCount(2, 'data.offices')
        ->assertJsonPath('data.permissions', []);
    $token = $signedIn->json('token');

    $this->withToken($token)->getJson('/api/v1/farmers')->assertStatus(409);

    $this->withToken($token)->postJson('/api/v1/auth/office', ['office_id' => tenIlsa()->id])
        ->assertOk()
        ->assertJsonPath('data.office.code', 'ilsa')
        ->assertJsonPath('data.role', 'admin');

    $this->withToken($token)->getJson('/api/v1/farmers')->assertOk();

    $this->withToken($token)->postJson('/api/v1/auth/office', ['office_id' => Tenant::FOUNDING_ID])
        ->assertOk()
        ->assertJsonPath('data.office.code', 'ifad')
        ->assertJsonPath('data.role', 'officer');

    expect(AuditEvent::query()->withoutGlobalScopes()->where('action', 'auth.office_switched')->where('actor_id', $person->id)->exists())->toBeTrue();
});

it('refuses an office the person has no access to', function () {
    $officer = tenUser(Tenant::FOUNDING_ID);
    tenIlsa();
    $token = signIn($officer);

    $this->withToken($token)->postJson('/api/v1/auth/office', ['office_id' => tenIlsa()->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('office_id');
});

it('opens an office and adds a person from the command line', function () {
    $person = tenUser(Tenant::FOUNDING_ID);
    Tenancy::forget();

    $this->artisan('offices:create', ['code' => 'ilsa', 'name' => 'ILSA'])->assertSuccessful();
    $this->artisan('offices:add-user', ['email' => $person->email, 'office' => 'ilsa', '--role' => ['mne']])->assertSuccessful();

    expect($person->tenants()->pluck('code')->sort()->values()->all())->toBe(['ifad', 'ilsa']);
    Tenancy::runAs(tenIlsa()->id, fn () => expect($person->fresh()->hasRole('mne'))->toBeTrue());
});

// ── Offices on the user form ────────────────────────────────────────────────

/** A sign-in already working in an office, as after the picker. */
function tenTokenIn(User $user, string $officeId): string
{
    $token = $user->createToken('api');
    $token->accessToken->forceFill(['tenant_id' => $officeId])->save();

    return $token->plainTextToken;
}

function tenBothAdmin(): User
{
    $admin = tenUser(Tenant::FOUNDING_ID, 'admin');
    app(TenantService::class)->addUser(tenIlsa(), $admin, ['admin']);

    return $admin;
}

it('offers the offices the editor manages people in, and no others', function () {
    $both = tenBothAdmin();
    $ilsaOnly = tenUser(tenIlsa()->id, 'admin');

    $codes = function (string $token): array {
        // The test client keeps the last signed-in user between requests.
        auth()->forgetGuards();

        return collect($this->withToken($token)->getJson('/api/v1/users/office-options')->assertOk()->json('data'))->pluck('code')->sort()->values()->all();
    };

    expect($codes(tenTokenIn($both, Tenant::FOUNDING_ID)))->toBe(['ifad', 'ilsa'])
        ->and($codes(tenTokenIn($ilsaOnly, tenIlsa()->id)))->toBe(['ilsa']);
});

it('makes a new person in two offices, with the same role in each', function () {
    $both = tenBothAdmin();

    $id = $this->withToken(tenTokenIn($both, Tenant::FOUNDING_ID))->postJson('/api/v1/users', [
        'name' => 'Two Offices',
        'email' => 'two@example.com',
        'password' => 'secretpass123',
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
        'offices' => [Tenant::FOUNDING_ID, tenIlsa()->id],
    ])->assertCreated()->json('data.id');

    $person = User::query()->find($id);
    expect($person->tenants()->pluck('code')->sort()->values()->all())->toBe(['ifad', 'ilsa']);
    Tenancy::runAs(tenIlsa()->id, fn () => expect($person->fresh()->hasRole('officer'))->toBeTrue());
});

it('adds an existing person to a second office from the edit form, and takes them out again', function () {
    $both = tenBothAdmin();
    $officer = tenUser(Tenant::FOUNDING_ID, 'officer');
    $payload = fn (array $offices) => [
        'name' => $officer->name,
        'email' => $officer->email,
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
        'offices' => $offices,
    ];

    $token = tenTokenIn($both, Tenant::FOUNDING_ID);
    $this->withToken($token)->putJson("/api/v1/users/{$officer->id}", $payload([Tenant::FOUNDING_ID, tenIlsa()->id]))
        ->assertOk()
        ->assertJsonCount(2, 'data.offices');
    Tenancy::runAs(tenIlsa()->id, fn () => expect($officer->fresh()->hasRole('officer'))->toBeTrue());

    $this->withToken($token)->putJson("/api/v1/users/{$officer->id}", $payload([Tenant::FOUNDING_ID]))->assertOk();
    expect($officer->tenants()->pluck('code')->all())->toBe(['ifad']);
    Tenancy::runAs(tenIlsa()->id, fn () => expect($officer->fresh()->hasRole('officer'))->toBeFalse());

    expect(AuditEvent::query()->withoutGlobalScopes()->where('action', 'user.offices_changed')->count())->toBe(2);
});

it('never lets an editor give or take an office they do not manage', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $both = tenUser(Tenant::FOUNDING_ID, 'officer');
    app(TenantService::class)->addUser(tenIlsa(), $both, ['officer']);
    $payload = fn (array $offices) => [
        'name' => $both->name,
        'email' => $both->email,
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
        'offices' => $offices,
    ];

    actingAs($ilsaAdmin)->putJson("/api/v1/users/{$both->id}", $payload([tenIlsa()->id, Tenant::FOUNDING_ID]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('offices');

    // Saving with only ILSA ticked leaves IFAD alone: it was never theirs to change.
    actingAs($ilsaAdmin)->putJson("/api/v1/users/{$both->id}", $payload([tenIlsa()->id]))->assertOk();
    expect($both->tenants()->pluck('code')->sort()->values()->all())->toBe(['ifad', 'ilsa']);
});

it('keeps every person in at least one office', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $officer = tenUser(tenIlsa()->id, 'officer');

    actingAs($ilsaAdmin)->putJson("/api/v1/users/{$officer->id}", [
        'name' => $officer->name,
        'email' => $officer->email,
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
        'offices' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors('offices');
});

it('shows an office the sign-ins of its people that carry no office, and nobody else\'s', function () {
    $ilsaAdmin = tenUser(tenIlsa()->id, 'admin');
    $both = tenUser(Tenant::FOUNDING_ID, 'officer');
    app(TenantService::class)->addUser(tenIlsa(), $both, ['officer']);
    $ifadOnly = tenUser(Tenant::FOUNDING_ID, 'officer');
    Tenancy::forget();

    // A person in two offices signs in before choosing one: no office on the row.
    (new AuditEvent)->forceFill(['action' => 'auth.login_succeeded', 'actor_id' => $both->id, 'tenant_id' => null])->save();
    (new AuditEvent)->forceFill(['action' => 'auth.logout', 'actor_id' => $both->id, 'tenant_id' => null])->save();
    (new AuditEvent)->forceFill(['action' => 'auth.login_succeeded', 'actor_id' => $ifadOnly->id, 'tenant_id' => null])->save();
    (new AuditEvent)->forceFill(['action' => 'farmer.created', 'actor_id' => $both->id, 'tenant_id' => Tenant::FOUNDING_ID])->save();

    $rows = actingAs($ilsaAdmin)->getJson('/api/v1/audit-events?per_page=100')->assertOk()->json('data');
    $seen = collect($rows)->map(fn ($r) => $r['action'].'|'.($r['actor']['id'] ?? $r['actor_id'] ?? ''))->all();

    expect($seen)->toContain('auth.login_succeeded|'.$both->id)
        ->and($seen)->toContain('auth.logout|'.$both->id)
        ->and($seen)->not->toContain('auth.login_succeeded|'.$ifadOnly->id)
        ->and($seen)->not->toContain('farmer.created|'.$both->id);
});
