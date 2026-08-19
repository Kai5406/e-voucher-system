<?php

use App\Models\MessageTemplate;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Services\Sms\MessageTemplateService;
use App\Support\PermissionsCatalog;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    app(MessageTemplateService::class)->sync();
});

function templateActor(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

// ── Catalog sync ─────────────────────────────────────────────────────────

it('creates an English row for every trigger in the catalog', function () {
    $codes = app(SmsTriggerCatalog::class)->codes();

    expect(MessageTemplate::count())->toBe(count($codes));
    foreach ($codes as $code) {
        expect(MessageTemplate::where('code', $code)->where('language', 'en')->exists())->toBeTrue();
    }
});

it('is idempotent and never overwrites edited wording', function () {
    $template = MessageTemplate::where('code', 'VOUCHER_ISSUED')->sole();
    $template->update(['body' => 'Custom wording for {farmer_name}, code {voucher_code}.']);

    $result = app(MessageTemplateService::class)->sync();

    // Sync must be safe to press twice. Clobbering an edit would silently undo
    // someone's work and re-send the shipped wording to every beneficiary.
    expect($result['created'])->toBe(0)
        ->and($template->fresh()->body)->toBe('Custom wording for {farmer_name}, code {voucher_code}.');
});

it('reports templates whose trigger has left the catalog without deleting them', function () {
    MessageTemplate::create(['code' => 'RETIRED_TRIGGER', 'language' => 'en', 'body' => 'Old wording.']);

    $result = app(MessageTemplateService::class)->sync();

    // Reported, not deleted — the row holds wording a human wrote.
    expect($result['orphaned'])->toContain('RETIRED_TRIGGER')
        ->and(MessageTemplate::where('code', 'RETIRED_TRIGGER')->exists())->toBeTrue();
});

// ── Rendering ────────────────────────────────────────────────────────────

it('substitutes braced placeholders', function () {
    $rendered = app(MessageTemplateService::class)
        ->render('Dear {farmer_name}, code {voucher_code}.', ['farmer_name' => 'John', 'voucher_code' => 'V-1']);

    expect($rendered)->toBe('Dear John, code V-1.');
});

it('leaves an unknown placeholder standing rather than blanking it', function () {
    $rendered = app(MessageTemplateService::class)->render('Dear {farmer_name}.', []);

    // "Dear {farmer_name}." is obviously broken and gets reported in minutes.
    // "Dear ." looks like a cosmetic glitch and survives a whole season.
    expect($rendered)->toBe('Dear {farmer_name}.');
});

it('does not treat a colon in ordinary text as a variable', function () {
    $rendered = app(MessageTemplateService::class)
        ->render('Entitlement: {entitlement}. Time: 10:32', ['entitlement' => 'NPK 50kg']);

    expect($rendered)->toBe('Entitlement: NPK 50kg. Time: 10:32');
});

it('falls back to the catalog default when no row exists', function () {
    MessageTemplate::query()->delete();

    // A beneficiary going untold because nobody pressed Sync is worse than
    // slightly stale wording.
    $rendered = app(MessageTemplateService::class)
        ->renderTrigger('VOUCHER_ISSUED', ['farmer_name' => 'John', 'voucher_code' => 'V-1', 'entitlement' => 'NPK']);

    expect($rendered)->toContain('John')->toContain('V-1');
});

it('sends nothing for a trigger that has been switched off', function () {
    MessageTemplate::where('code', 'VOUCHER_CANCELLED')->update(['is_active' => false]);

    expect(app(MessageTemplateService::class)->renderTrigger('VOUCHER_CANCELLED', []))->toBeNull();
});

it('falls back to English when a translation is missing', function () {
    $rendered = app(MessageTemplateService::class)
        ->renderTrigger('VOUCHER_ISSUED', ['farmer_name' => 'John'], 'ny');

    // A missing translation must never block a message.
    expect($rendered)->toContain('John');
});

// ── Segment costing ──────────────────────────────────────────────────────

it('counts SMS segments the way a carrier bills them', function (string $body, int $segments, string $encoding) {
    $result = app(MessageTemplateService::class)->segmentation($body);

    expect($result['segments'])->toBe($segments)
        ->and($result['encoding'])->toBe($encoding);
})->with([
    'empty' => ['', 1, 'GSM-7'],
    'exactly one segment' => [str_repeat('a', 160), 1, 'GSM-7'],
    // 161 characters does not cost 1.006 segments — it costs two, because a
    // multipart message spends 7 bits per part on the join.
    'one over' => [str_repeat('a', 161), 2, 'GSM-7'],
    'two segments' => [str_repeat('a', 306), 2, 'GSM-7'],
    // A curly quote pasted from a word processor drops the limit to 70.
    'unicode forces UCS-2' => ['Dear farmer’s wife', 1, 'UCS-2'],
]);

// ── The builder API ──────────────────────────────────────────────────────

it('serves the trigger catalog with variables and samples', function () {
    $response = actingAs(templateActor(), 'sanctum')
        ->getJson('/api/v1/message-templates/catalog')
        ->assertOk();

    $issued = collect($response->json('data.triggers'))->firstWhere('code', 'VOUCHER_ISSUED');

    expect($issued['label'])->toBe('Voucher issued')
        ->and(collect($issued['variables'])->pluck('placeholder'))->toContain('{voucher_code}')
        ->and(collect($issued['variables'])->firstWhere('name', 'voucher_code')['sample'])->not->toBeEmpty();
});

it('returns each template with its variable palette and cost', function () {
    actingAs(templateActor(), 'sanctum')
        ->getJson('/api/v1/message-templates?code=VOUCHER_ISSUED')
        ->assertOk()
        ->assertJsonPath('data.0.code', 'VOUCHER_ISSUED')
        ->assertJsonPath('data.0.label', 'Voucher issued')
        ->assertJsonPath('data.0.is_default', true)
        ->assertJsonStructure(['data' => [['variables', 'preview', 'characters', 'segments', 'encoding']]]);
});

it('saves new wording', function () {
    $template = MessageTemplate::where('code', 'VOUCHER_CANCELLED')->sole();
    $actor = templateActor();

    actingAs($actor, 'sanctum')
        ->putJson("/api/v1/message-templates/{$template->id}", [
            'body' => 'Hi {farmer_name}, voucher {voucher_code} is cancelled.',
        ])
        ->assertOk()
        ->assertJsonPath('data.is_default', false);

    expect($template->fresh()->body)->toBe('Hi {farmer_name}, voucher {voucher_code} is cancelled.')
        ->and($template->fresh()->updated_by_id)->toBe($actor->id);
});

it('refuses wording that uses a variable the trigger never supplies', function () {
    $template = MessageTemplate::where('code', 'VOUCHER_CANCELLED')->sole();
    $original = $template->body;

    // Without this check an editor ships {dealer_name} as literal text to every
    // beneficiary in the country, and nothing downstream notices.
    actingAs(templateActor(), 'sanctum')
        ->putJson("/api/v1/message-templates/{$template->id}", [
            'body' => 'Hi {farmer_name}, voucher {voucher_code} cancelled at {dealer_name}.',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('body');

    expect($template->fresh()->body)->toBe($original);
});

it('restores the shipped wording on reset', function () {
    $template = MessageTemplate::where('code', 'VOUCHER_ISSUED')->sole();
    $default = $template->body;
    $template->update(['body' => 'Something else entirely for {farmer_name}.']);

    actingAs(templateActor(), 'sanctum')
        ->postJson("/api/v1/message-templates/{$template->id}/reset")
        ->assertOk();

    expect($template->fresh()->body)->toBe($default);
});

it('previews a draft with sample values and flags its problems', function () {
    actingAs(templateActor(), 'sanctum')
        ->postJson('/api/v1/message-templates/preview', [
            'code' => 'VOUCHER_ISSUED',
            'body' => 'Hi {farmer_name}, code {voucher_code}, at {dealer_name}.',
        ])
        ->assertOk()
        ->assertJsonPath('data.rendered', 'Hi John, code V-7QK4M2, at {dealer_name}.')
        ->assertJsonPath('data.unknown_variables', ['dealer_name'])
        ->assertJsonPath('data.segments', 1);
});

it('reports variables a draft has stopped using', function () {
    actingAs(templateActor(), 'sanctum')
        ->postJson('/api/v1/message-templates/preview', [
            'code' => 'VOUCHER_ISSUED',
            'body' => 'Hi {farmer_name}.',
        ])
        ->assertOk()
        // Not an error — but dropping {voucher_code} by accident should be
        // visible before it ships.
        ->assertJsonPath('data.unused_variables', ['voucher_code', 'entitlement', 'package_name', 'season']);
});

it('rejects a preview for a code that is not a trigger', function () {
    actingAs(templateActor(), 'sanctum')
        ->postJson('/api/v1/message-templates/preview', ['code' => 'MADE_UP', 'body' => 'Hello.'])
        ->assertStatus(422);
});

// ── Permissions ──────────────────────────────────────────────────────────

it('lets a viewer read templates but not edit them', function () {
    $template = MessageTemplate::where('code', 'VOUCHER_ISSUED')->sole();

    actingAs(templateActor('mne'), 'sanctum')
        ->getJson('/api/v1/message-templates')
        ->assertOk();

    // Editing wording that reaches every beneficiary at once is a different
    // power from reading it.
    actingAs(templateActor('mne'), 'sanctum')
        ->putJson("/api/v1/message-templates/{$template->id}", ['body' => 'Rewritten by M&E.'])
        ->assertForbidden();
});

it('denies templates entirely to a role without notifications access', function () {
    actingAs(templateActor('dealer'), 'sanctum')
        ->getJson('/api/v1/message-templates')
        ->assertForbidden();
});
