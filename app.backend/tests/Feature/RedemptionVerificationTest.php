<?php

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Enums\VerificationMethod;
use App\Enums\VerificationPolicy;
use App\Models\AgroDealer;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\Package;
use App\Models\Redemption;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\VerificationTicket;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    // The policy is cached for 60 seconds. Without this, a test that sets
    // BIOMETRIC leaves the next one reading it.
    app(SettingsService::class)->flush();
});

/* ─────────────────────────── helpers ──────────────────────────────────── */

/**
 * A validated beneficiary with a voucher, and an accredited shop with a
 * linked dealer user.
 *
 * @return array{voucher: Voucher, package: Package, member: Farmer, chair: Farmer, dealer: AgroDealer, dealerUser: User}
 */
function verifyRedemptionCtx(): array
{
    // Callable more than once in a test: one scenario needs a second counter
    // with its own beneficiaries, so everything unique is suffixed rather
    // than fixed.
    $tag = strtoupper(substr(uniqid(), -6));

    $season = Season::query()->firstOrCreate(
        ['name' => '2026/27'],
        ['year' => 2026, 'is_active' => true],
    );

    $package = (new PackageService)->create([
        'season_id' => $season->id,
        'name' => 'Basal only '.$tag,
        'type' => 'FERTILIZER',
        'allows_partial_redemption' => false,
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50, 'order' => 0]],
    ]);

    $district = testDistrict();
    $epa = testEpa();
    $group = (new GroupService)->create([
        'name' => 'Verification Counter Club '.$tag,
        'type' => 'CLUB',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
    ]);
    clearForAllocation($group);

    $farmers = new FarmerService;
    $chair = $farmers->create([
        'group_id' => $group->id, 'full_name' => 'Mary Banda', 'national_id' => 'CH'.$tag,
        'phone' => '0999100001', 'gender' => 'F', 'age' => 45, 'household_size' => 6,
        'office_role' => 'CHAIRPERSON', 'validation_status' => 'VALIDATED',
    ]);
    $member = $farmers->create([
        'group_id' => $group->id, 'full_name' => 'John Phiri', 'national_id' => 'ME'.$tag,
        'phone' => '0999100002', 'gender' => 'M', 'age' => 34, 'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]);

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $member->id,
        'package_id' => $package->id,
    ]);

    $dealerUser = User::factory()->dealer()->create();
    $dealerUser->assignRole('dealer');
    AgroDealer::create([
        'shop_code' => 'VSHOP'.substr(uniqid(), -4),
        'shop_name' => 'Kanengo Agro Supplies',
        'owner_name' => 'Owner',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
        'user_id' => $dealerUser->id,
    ]);

    $dealer = AgroDealer::query()->where('user_id', $dealerUser->id)->firstOrFail();

    return compact('voucher', 'package', 'member', 'chair', 'dealer', 'dealerUser');
}

function enrolFinger(Farmer $farmer, FingerPosition $finger = FingerPosition::RIGHT_THUMB): FarmerFingerprint
{
    return FarmerFingerprint::create([
        'farmer_id' => $farmer->getKey(),
        'finger' => $finger,
        'template_format' => TemplateFormat::ISO_19794_2,
        'template' => base64_encode(str_repeat('t', 150)),
        'quality' => 88,
        'captured_at' => now(),
    ]);
}

/** A ticket as `POST verify/identity` would have issued it. */
function issueTicket(Farmer $farmer, User $to, array $overrides = []): VerificationTicket
{
    return VerificationTicket::create(array_merge([
        'farmer_id' => $farmer->getKey(),
        'finger' => FingerPosition::RIGHT_THUMB->value,
        'templates_served' => 1,
        'issued_to_id' => $to->getKey(),
        'issued_at' => now(),
        'expires_at' => now()->addMinutes(15),
    ], $overrides));
}

/* ──────────── the rule: a number alone must not pay out ───────────────── */

it('refuses a hand-over that does not say how the person was checked', function () {
    $ctx = verifyRedemptionCtx();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $ctx['voucher']->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_method']);

    // Nothing was handed over. A refused verification must leave no trace of a
    // redemption, or the voucher is burnt and the farmer gets nothing.
    expect(Redemption::query()->count())->toBe(0);
    expect($ctx['voucher']->fresh()->status)->toBe('ISSUED');
});

it('refuses a method it does not recognise rather than guessing one', function () {
    $ctx = verifyRedemptionCtx();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'TRUST_ME',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_method']);

    expect(Redemption::query()->count())->toBe(0);
});

it('accepts a checked ID card and records it on every row', function () {
    $ctx = verifyRedemptionCtx();

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
        ])
        ->assertCreated();

    expect($response->json('data.verification.method'))->toBe('NATIONAL_ID')
        ->and($response->json('data.verification.overridden'))->toBeFalse();

    $row = Redemption::query()->firstOrFail();
    expect($row->verification_method)->toBe(VerificationMethod::NATIONAL_ID)
        // The policy in force on the day, copied onto the row, so tightening
        // it later does not make this look like a violation.
        ->and($row->verification_policy)->toBe(VerificationPolicy::SECOND_FACTOR)
        ->and($row->verification_overridden)->toBeFalse();
});

it('lower-cases are the same claim as upper-cases', function () {
    $ctx = verifyRedemptionCtx();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'national_id',
        ])
        ->assertCreated();

    expect(Redemption::query()->firstOrFail()->verification_method)
        ->toBe(VerificationMethod::NATIONAL_ID);
});

/* ─────────────── a fingerprint claim has to be anchored ───────────────── */

it('refuses a fingerprint claim with no ticket behind it', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['member']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_ticket_id']);

    // This is the whole point of the ticket: FINGERPRINT is the
    // strongest-looking value in the enum and the easiest one to type.
    expect(Redemption::query()->count())->toBe(0);
});

it('accepts a fingerprint claim backed by a live ticket, and spends it', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['member']);
    $ticket = issueTicket($ctx['member'], $ctx['dealerUser']);

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticket->getKey(),
            'verification_score' => 173,
        ])
        ->assertCreated();

    expect($response->json('data.verification.method'))->toBe('FINGERPRINT');

    $row = Redemption::query()->firstOrFail();
    expect($row->verification_ticket_id)->toBe($ticket->getKey())
        ->and($row->verification_score)->toBe(173)
        // The finger comes off the ticket, not the request: the ticket is what
        // the server actually served.
        ->and($row->verification_finger)->toBe('RIGHT_THUMB')
        ->and($row->verification_offline)->toBeFalse();

    $ticket->refresh();
    expect($ticket->used_at)->not->toBeNull()
        ->and($ticket->used_for_voucher_id)->toBe($ctx['voucher']->id);
});

it('refuses a ticket issued for somebody else', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['member']);

    // A ticket for the chairperson cannot pay out the member's voucher. This
    // is what makes a ticket more than a receipt for "somebody scanned
    // something".
    $ticket = issueTicket($ctx['chair'], $ctx['dealerUser']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticket->getKey(),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_ticket_id']);

    expect(Redemption::query()->count())->toBe(0);
    expect($ticket->fresh()->used_at)->toBeNull();
});

it('refuses an expired ticket', function () {
    $ctx = verifyRedemptionCtx();
    $ticket = issueTicket($ctx['member'], $ctx['dealerUser'], [
        'issued_at' => now()->subHour(),
        'expires_at' => now()->subMinutes(45),
    ]);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticket->getKey(),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_ticket_id']);
});

it('refuses a ticket that has already been spent', function () {
    $ctx = verifyRedemptionCtx();
    $ticket = issueTicket($ctx['member'], $ctx['dealerUser']);
    $ticket->forceFill(['used_at' => now()])->save();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticket->getKey(),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_ticket_id']);
});

it('refuses a ticket another user earned', function () {
    $ctx = verifyRedemptionCtx();

    $otherDealer = User::factory()->dealer()->create();
    $otherDealer->assignRole('dealer');

    // A fingerprint check done at one shop must not authorise a hand-over at
    // another.
    $ticket = issueTicket($ctx['member'], $otherDealer);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticket->getKey(),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_ticket_id']);
});

it('records an offline fingerprint match as offline', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['member']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_offline' => true,
            'verification_finger' => 'LEFT_THUMB',
        ])
        ->assertCreated();

    $row = Redemption::query()->firstOrFail();
    // A fingerprint match, and weaker evidence than one the server can
    // corroborate. Both halves stay visible.
    expect($row->verification_method)->toBe(VerificationMethod::FINGERPRINT)
        ->and($row->verification_offline)->toBeTrue()
        ->and($row->verification_ticket_id)->toBeNull()
        ->and($row->verification_finger)->toBe('LEFT_THUMB');
});

/* ───────────── the ticket really is issued by verify/identity ─────────── */

it('issues a ticket when a template is served, and that ticket redeems', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['member']);

    $lookup = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/verify/identity', ['national_id' => $ctx['member']->national_id])
        ->assertOk();

    $ticketId = $lookup->json('meta.verification_ticket');
    expect($ticketId)->not->toBeNull();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticketId,
        ])
        ->assertCreated();

    expect(VerificationTicket::query()->firstOrFail()->used_at)->not->toBeNull();
});

it('issues no ticket when the beneficiary has no fingerprint on file', function () {
    $ctx = verifyRedemptionCtx();

    $lookup = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/verify/identity', ['national_id' => $ctx['member']->national_id])
        ->assertOk();

    // There was no template to match against, so there is nothing to vouch
    // for. A ticket here would let a counter claim a fingerprint match against
    // somebody who has never scanned one.
    expect($lookup->json('meta.fingerprints_served'))->toBe(0)
        ->and($lookup->json('meta.verification_ticket'))->toBeNull()
        ->and(VerificationTicket::query()->count())->toBe(0);
});

/* ──────────────────── the group leader is the one checked ─────────────── */

it('verifies the group leader, not the absent beneficiary', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['chair']);

    // A ticket for the beneficiary is no use: it is the LEADER standing at the
    // counter, and checking the absent member's finger would be checking a
    // finger nobody present has.
    $memberTicket = issueTicket($ctx['member'], $ctx['dealerUser']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $ctx['chair']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $memberTicket->getKey(),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_ticket_id']);

    // The leader's own ticket works.
    $chairTicket = issueTicket($ctx['chair'], $ctx['dealerUser']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $ctx['chair']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $chairTicket->getKey(),
        ])
        ->assertCreated();
});

/* ─────────────────────────── the override ─────────────────────────────── */

it('refuses an override from a dealer who does not hold the permission', function () {
    $ctx = verifyRedemptionCtx();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'OVERRIDE',
            'verification_note' => 'Fingers will not read at all and no card.',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_method']);

    expect(Redemption::query()->count())->toBe(0);
});

it('grants nobody the override permission by default', function () {
    // The same shape of test that keeps `farmers.read_biometrics` and
    // `voucher_numbering.recalibrate` unheld. An admin has to hand this out on
    // purpose, because it is the one grant that lets fertiliser go out with
    // nothing checked.
    foreach (['officer', 'dealer', 'mne'] as $role) {
        $user = User::factory()->create();
        $user->assignRole($role);

        expect($user->can('redemptions.override_verification'))->toBeFalse();
    }
});

it('allows an override with the permission, a reason, and a flag on the row', function () {
    $ctx = verifyRedemptionCtx();
    $ctx['dealerUser']->givePermissionTo('redemptions.override_verification');

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'OVERRIDE',
            'verification_note' => 'Both hands bandaged after an accident; chief vouched for him.',
        ])
        ->assertCreated();

    $row = Redemption::query()->firstOrFail();
    expect($row->verification_overridden)->toBeTrue()
        ->and($row->verification_note)->toContain('bandaged');
});

it('refuses an override with no reason, or a reason too short to mean anything', function () {
    $ctx = verifyRedemptionCtx();
    $ctx['dealerUser']->givePermissionTo('redemptions.override_verification');

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'OVERRIDE',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_note']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'OVERRIDE',
            'verification_note' => 'ok',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['verification_note']);

    expect(Redemption::query()->count())->toBe(0);
});

/* ──────────────────────────── the policy ──────────────────────────────── */

it('refuses an ID card when the policy is fingerprint-only', function () {
    $ctx = verifyRedemptionCtx();
    app(SettingsService::class)->setVerificationPolicy(VerificationPolicy::BIOMETRIC);

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
        ])
        ->assertStatus(422);

    // The refusal has to tell the dealer what to do next, not just that they
    // are wrong — otherwise they argue with the beneficiary about software.
    expect($response->json('errors.verification_method.0'))->toContain('scan a finger');

    expect(Redemption::query()->count())->toBe(0);
});

it('still accepts a fingerprint when the policy is fingerprint-only', function () {
    $ctx = verifyRedemptionCtx();
    app(SettingsService::class)->setVerificationPolicy(VerificationPolicy::BIOMETRIC);
    $ticket = issueTicket($ctx['member'], $ctx['dealerUser']);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $ticket->getKey(),
        ])
        ->assertCreated();

    expect(Redemption::query()->firstOrFail()->verification_policy)
        ->toBe(VerificationPolicy::BIOMETRIC);
});

it('falls back to second-factor when the policy setting is unreadable', function () {
    $settings = app(SettingsService::class);
    $settings->set(SettingsService::REDEMPTION_VERIFICATION_POLICY, 'NONSENSE');
    $settings->flush();

    // Not the strictest value, and not an off switch either — there is no off
    // switch. A broken setting must not stop a counter serving people, and
    // must not let a bare voucher number through.
    expect($settings->verificationPolicy())->toBe(VerificationPolicy::SECOND_FACTOR);
});

it('has no policy that accepts a voucher number alone', function () {
    foreach (VerificationPolicy::cases() as $policy) {
        expect($policy->acceptedMethods())->not->toBeEmpty();

        // Every policy demands a real check. An override is a named person
        // taking responsibility, never a configuration state.
        foreach ($policy->acceptedMethods() as $method) {
            expect($method)->not->toBe(VerificationMethod::OVERRIDE);
        }
    }
});

it('reports the policy with the coverage it would cost to tighten', function () {
    $ctx = verifyRedemptionCtx();
    enrolFinger($ctx['chair']);

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->getJson('/api/v1/redemptions/verification-policy')
        ->assertOk();

    // Two validated beneficiaries, one enrolled. Switching to
    // fingerprint-only would push the other onto the override path, and the
    // person making that decision should see the number first.
    expect($response->json('data.policy'))->toBe('SECOND_FACTOR')
        ->and($response->json('data.biometric_coverage.validated'))->toBe(2)
        ->and($response->json('data.biometric_coverage.enrolled'))->toBe(1)
        ->and($response->json('data.tightening_would_exclude'))->toBe(1)
        ->and($response->json('meta.no_off_switch'))->toBeTrue();
});

it('lets an admin change the policy, with a reason, and nobody else', function () {
    $ctx = verifyRedemptionCtx();

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    actingAs($admin, 'sanctum')
        ->putJson('/api/v1/redemptions/verification-policy', [
            'policy' => 'BIOMETRIC',
            'note' => 'Enrolment reached 96% in both districts on 2026-11-01.',
        ])
        ->assertOk()
        ->assertJsonPath('data.policy', 'BIOMETRIC');

    actingAs($ctx['dealerUser'], 'sanctum')
        ->putJson('/api/v1/redemptions/verification-policy', [
            'policy' => 'SECOND_FACTOR',
            'note' => 'Putting it back because it is inconvenient.',
        ])
        ->assertForbidden();

    app(SettingsService::class)->flush();
    expect(app(SettingsService::class)->verificationPolicy())->toBe(VerificationPolicy::BIOMETRIC);
});

it('refuses a policy change with no reason', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    actingAs($admin, 'sanctum')
        ->putJson('/api/v1/redemptions/verification-policy', ['policy' => 'BIOMETRIC'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['note']);
});

/* ──────────────────────────── the audit trail ─────────────────────────── */

it('audits an accepted verification and a refused one', function () {
    $ctx = verifyRedemptionCtx();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
        ])
        ->assertCreated();

    $accepted = AuditEvent::query()->where('action', 'redemption.verified')->firstOrFail();
    expect($accepted->meta['method'])->toBe('NATIONAL_ID')
        ->and($accepted->meta['verified_person'])->toBe('John Phiri')
        ->and($accepted->outcome)->toBe(AuditEvent::OUTCOME_SUCCESS);

    // A refusal is written down too. A run of these from one account is
    // somebody working out which checks can be skipped, and it is invisible if
    // only the hand-overs that succeeded are recorded.
    $otherCtx = verifyRedemptionCtx();
    $strangerTicket = issueTicket($otherCtx['chair'], $otherCtx['dealerUser']);

    actingAs($otherCtx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $otherCtx['voucher']->id,
            'verification_method' => 'FINGERPRINT',
            'verification_ticket_id' => $strangerTicket->getKey(),
        ])
        ->assertStatus(422);

    $refused = AuditEvent::query()->where('action', 'redemption.verification_refused')->firstOrFail();
    expect($refused->meta['result'])->toBe('ticket_wrong_person')
        ->and($refused->outcome)->toBe(AuditEvent::OUTCOME_FAILURE);
});

/* ───────────────── what a reader sees for an old row ──────────────────── */

it('says plainly that an old hand-over was never verified', function () {
    $ctx = verifyRedemptionCtx();
    $item = $ctx['package']->items->first();

    // A row as it existed before phase 3. Backfilling these with a method
    // would be writing down a check nobody performed, which is worse than a
    // blank: a false record reads as true for years.
    $row = Redemption::create([
        'voucher_id' => $ctx['voucher']->id,
        'package_item_id' => $item->id,
        'input_name' => $item->input_name,
        'unit' => $item->unit,
        'quantity' => $item->quantity,
        'agro_dealer_id' => $ctx['dealer']->id,
        'completes_voucher' => true,
        'channel' => 'WEB',
        'redeemed_at' => now()->subMonth(),
    ]);

    expect($row->verification_method)->toBeNull()
        ->and($row->verificationSummary())->toContain('Not recorded');
});
