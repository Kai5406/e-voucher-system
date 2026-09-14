<?php

use App\Enums\SmsLanguage;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\MessageTemplate;
use App\Models\OutboxMessage;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\Sms\MessageTemplateService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    app(MessageTemplateService::class)->sync();
});

function languageActor(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * A group in the given language with one validated member, and a package to
 * allocate against.
 *
 * @return array{group: Group, farmer: Farmer, packageId: string}
 */
function languageCtx(string $groupLanguage = 'tum', ?string $farmerLanguage = null): array
{
    $season = Season::create(['name' => '2026/27', 'year' => 2026, 'is_active' => true]);
    $package = (new PackageService)->create([
        'season_id' => $season->id,
        'name' => 'Starter Pack',
        'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Vibangalala Club',
        'type' => 'CLUB',
        'language' => $groupLanguage,
    ]));
    clearForAllocation($group);

    $farmer = (new FarmerService)->create(array_merge(testFarmerLocation(), [
        'group_id' => $group->id,
        'full_name' => 'Tamara Nyirenda',
        'national_id' => 'LN000001',
        'phone' => '0999100001',
        'language' => $farmerLanguage,
        'gender' => 'F',
        'age' => 41,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]));

    return ['group' => $group, 'farmer' => $farmer, 'packageId' => $package->id];
}

// ─────────────────────────────────────────────────────────────────────────────
// Where the language lives
// ─────────────────────────────────────────────────────────────────────────────

it('registers a new group in Chichewa unless told otherwise', function () {
    $response = actingAs(languageActor('officer'), 'sanctum')
        ->postJson('/api/v1/groups', array_merge(testLocation(), ['name' => 'Bazale Club', 'type' => 'CLUB']))
        ->assertCreated();

    expect($response->json('data.language'))->toBe('ny')
        ->and($response->json('data.language_label'))->toBe('Chichewa');

    actingAs(languageActor('officer'), 'sanctum')
        ->postJson('/api/v1/groups', array_merge(testLocation(), ['name' => 'Mbawa Club', 'type' => 'CLUB', 'language' => 'tum']))
        ->assertCreated()
        ->assertJsonPath('data.language', 'tum');

    actingAs(languageActor('officer'), 'sanctum')
        ->postJson('/api/v1/groups', array_merge(testLocation(), ['name' => 'Elsewhere', 'type' => 'CLUB', 'language' => 'fr']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['language']);
});

it('texts a farmer in the group\'s language until they choose their own', function () {
    $ctx = languageCtx(groupLanguage: 'tum');

    expect($ctx['farmer']->language)->toBeNull()
        ->and($ctx['farmer']->smsLanguage())->toBe(SmsLanguage::TUMBUKA);

    // The resource says both: what they chose (nothing) and what they get.
    $data = actingAs(languageActor('officer'), 'sanctum')
        ->getJson('/api/v1/farmers/'.$ctx['farmer']->id)
        ->assertOk()
        ->json('data');
    expect($data['language'])->toBeNull()
        ->and($data['sms_language'])->toBe('tum')
        ->and($data['sms_language_label'])->toBe('Tumbuka')
        ->and($data['group']['language'])->toBe('tum');

    // Their own choice wins over the group's.
    actingAs(languageActor('officer'), 'sanctum')
        ->putJson('/api/v1/farmers/'.$ctx['farmer']->id, [
            ...testFarmerLocation(),
            'group_id' => $ctx['group']->id,
            'full_name' => 'Tamara Nyirenda',
            'national_id' => 'LN000001',
            'phone' => '0999100001',
            'language' => 'en',
            'gender' => 'F',
            'age' => 41,
            'household_size' => 4,
        ])
        ->assertOk()
        ->assertJsonPath('data.language', 'en')
        ->assertJsonPath('data.sms_language', 'en');

    // Changing the group moves every member who has not chosen.
    $ctx['group']->forceFill(['language' => 'ny'])->save();
    expect($ctx['farmer']->fresh()->smsLanguage())->toBe(SmsLanguage::ENGLISH);

    $ctx['farmer']->fresh()->forceFill(['language' => null])->save();
    expect($ctx['farmer']->fresh()->load('group')->smsLanguage())->toBe(SmsLanguage::CHICHEWA);
});

// ─────────────────────────────────────────────────────────────────────────────
// The language reaches the message
// ─────────────────────────────────────────────────────────────────────────────

it('queues voucher messages in the farmer\'s language', function () {
    Queue::fake();
    $ctx = languageCtx(groupLanguage: 'tum');

    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['packageId']]);

    $queued = OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole();
    expect($queued->language)->toBe(SmsLanguage::TUMBUKA);
});

it('queues in the farmer\'s own language when they have chosen one', function () {
    Queue::fake();
    $ctx = languageCtx(groupLanguage: 'tum', farmerLanguage: 'ny');

    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['packageId']]);

    expect(OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole()->language)->toBe(SmsLanguage::CHICHEWA);
});

it('delivers a queued message in the language it was queued with', function () {
    $ctx = languageCtx(groupLanguage: 'ny');
    $templates = app(MessageTemplateService::class);
    $draft = $templates->createTranslation('VOUCHER_ISSUED', SmsLanguage::CHICHEWA);
    $templates->updateBody($draft, 'Wokondedwa {farmer_name}, voucha {voucher_code}: {entitlement}.', isActive: true);

    config(['sms.gateway' => 'africastalking', 'africastalking.api_key' => 'test-key', 'africastalking.username' => 'sandbox']);
    Http::fake(['*' => Http::response([
        'SMSMessageData' => ['Recipients' => [[
            'statusCode' => 101, 'status' => 'Success', 'cost' => 'MWK 20.0000', 'messageId' => 'ATXid_1',
        ]]],
    ])]);

    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['packageId']]);
    $queued = OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole();
    expect($queued->language)->toBe(SmsLanguage::CHICHEWA);

    artisan('outbox:process')->assertSuccessful();

    expect($queued->fresh()->state->value)->toBe('SENT');
    Http::assertSent(fn ($request) => str_contains(urldecode((string) $request->body()), 'Wokondedwa Tamara'));
});

it('renders the translation once it is written and switched on, and English until then', function () {
    $templates = app(MessageTemplateService::class);
    $vars = ['farmer_name' => 'Tamara', 'voucher_code' => 'V-1'];

    // No Chichewa row at all: English.
    expect($templates->renderTrigger('VOUCHER_CANCELLED', $vars, 'ny'))->toContain('Dear Tamara');

    // A translation that has been started but not switched on: still English.
    $draft = $templates->createTranslation('VOUCHER_CANCELLED', SmsLanguage::CHICHEWA);
    expect($draft->is_active)->toBeFalse()
        ->and($templates->renderTrigger('VOUCHER_CANCELLED', $vars, 'ny'))->toContain('Dear Tamara');

    // Written and on: Chichewa for Chichewa farmers, English for the rest.
    $templates->updateBody($draft, 'Wokondedwa {farmer_name}, voucha {voucher_code} yathetsedwa.', isActive: true);
    expect($templates->renderTrigger('VOUCHER_CANCELLED', $vars, 'ny'))->toBe('Wokondedwa Tamara, voucha V-1 yathetsedwa.')
        ->and($templates->renderTrigger('VOUCHER_CANCELLED', $vars, 'tum'))->toContain('Dear Tamara')
        ->and($templates->renderTrigger('VOUCHER_CANCELLED', $vars))->toContain('Dear Tamara');

    // Switching the trigger off (the English row) silences every language.
    MessageTemplate::where('code', 'VOUCHER_CANCELLED')->where('language', 'en')->update(['is_active' => false]);
    expect($templates->renderTrigger('VOUCHER_CANCELLED', $vars, 'ny'))->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// Starting a translation from the console
// ─────────────────────────────────────────────────────────────────────────────

it('starts a translation prefilled with the English wording, switched off', function () {
    $english = MessageTemplate::where('code', 'VOUCHER_ISSUED')->where('language', 'en')->sole();
    $actor = languageActor();

    $response = actingAs($actor, 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'VOUCHER_ISSUED', 'language' => 'ny'])
        ->assertCreated();

    expect($response->json('data.language'))->toBe('ny')
        ->and($response->json('data.body'))->toBe($english->body)
        ->and($response->json('data.is_active'))->toBeFalse();

    $row = MessageTemplate::where('code', 'VOUCHER_ISSUED')->where('language', 'ny')->sole();
    expect($row->updated_by_id)->toBe($actor->id);
});

it('refuses a second translation in the same language, English, and unknown triggers', function () {
    actingAs(languageActor(), 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'VOUCHER_ISSUED', 'language' => 'ny'])
        ->assertCreated();

    actingAs(languageActor(), 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'VOUCHER_ISSUED', 'language' => 'ny'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['language']);

    actingAs(languageActor(), 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'VOUCHER_ISSUED', 'language' => 'en'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['language']);

    actingAs(languageActor(), 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'NOT_A_TRIGGER', 'language' => 'ny'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code']);

    actingAs(languageActor(), 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'VOUCHER_ISSUED', 'language' => 'sw'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['language']);
});

it('lets a viewer see translations but not start them', function () {
    actingAs(languageActor('mne'), 'sanctum')
        ->postJson('/api/v1/message-templates', ['code' => 'VOUCHER_ISSUED', 'language' => 'ny'])
        ->assertForbidden();
});
