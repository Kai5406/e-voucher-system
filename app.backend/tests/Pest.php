<?php

use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\GroupVillageHead;
use App\Models\LoginChallenge;
use App\Models\Section;
use App\Models\TraditionalAuthority;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Idempotently create + return the Lilongwe West district row used by most
 * test fixtures. The 7 valid agricultural districts are BLK, LLE, LLW,
 * DAE, DAW, MZN, MZS — see AdminUnitsSeeder. Tests that need other
 * districts call testDistrict('BLK', 'Balaka', '901') etc.
 */
function testDistrict(string $code = 'LLW', string $name = 'Lilongwe West', string $voteCode = '911'): District
{
    return District::firstOrCreate(
        ['code' => $code],
        ['vote_code' => $voteCode, 'name' => $name, 'sort_order' => 1],
    );
}

/**
 * Idempotently create + return a minimal EPA under the test district.
 * Group + dealer fixtures use this to satisfy `epa_id` validation.
 */
function testEpa(): ExtensionPlanningArea
{
    $district = testDistrict();

    return ExtensionPlanningArea::firstOrCreate(
        ['code' => 'EPA-TEST'],
        ['district_id' => $district->id, 'name' => 'Test EPA'],
    );
}

/**
 * Idempotently create + return a minimal village under the test district,
 * with its own TA and GVH so the FK chain is valid.
 */
function testVillage(): Village
{
    $district = testDistrict();
    $ta = TraditionalAuthority::firstOrCreate(
        ['code' => 'TA-TEST'],
        ['district_id' => $district->id, 'name' => 'Test TA'],
    );
    $gvh = GroupVillageHead::firstOrCreate(
        ['code' => 'GVH-TEST'],
        ['ta_id' => $ta->id, 'name' => 'Test GVH'],
    );

    return Village::firstOrCreate(
        ['code' => 'VIL-TEST'],
        ['gvh_id' => $gvh->id, 'name' => 'Test Village'],
    );
}

/**
 * Idempotently create + return a minimal section under the test EPA.
 */
function testSection(): Section
{
    $epa = testEpa();

    return Section::firstOrCreate(
        ['code' => 'SEC-TEST'],
        ['epa_id' => $epa->id, 'name' => 'Test Section'],
    );
}

/**
 * Standard location FK pair for a group / dealer fixture (District + EPA).
 * Use as `array_merge(testLocation(), ['name' => 'X', ...])`.
 *
 * @return array<string, string>
 */
function testLocation(): array
{
    return [
        'district_id' => testDistrict()->id,
        'epa_id' => testEpa()->id,
    ];
}

/**
 * Full farmer-level chain. Mirrors what a real registration captures
 * (TA → GVH → Village + Section). Group/dealer fixtures use `testLocation()`;
 * farmer fixtures merge this in to populate the chain too.
 *
 * @return array<string, string>
 */
function testFarmerLocation(): array
{
    $village = testVillage();

    return [
        'ta_id' => $village->groupVillageHead->ta_id,
        'gvh_id' => $village->gvh_id,
        'village_id' => $village->id,
        'section_id' => testSection()->id,
    ];
}

/**
 * Standard payload for the three group office-bearers. Keeps test files terse —
 * stakeholder requires all three to be filled, so every group-create test
 * carries this trio. Override individual fields via `array_merge`.
 *
 * @return array<string, string>
 */
function testGroupLeaders(): array
{
    return [
        'chairperson_name' => 'Mary Banda',
        'chairperson_national_id' => 'AB12CD34',
        'chairperson_phone' => '0999000111',
        'secretary_name' => 'Grace Phiri',
        'secretary_national_id' => 'EF56GH78',
        'secretary_phone' => '0999000222',
        'treasurer_name' => 'James Mhone',
        'treasurer_national_id' => 'IJ90KL12',
        'treasurer_phone' => '0999000333',
    ];
}

/**
 * Complete a sign-in end to end and return the bearer token.
 *
 * Sign-in is two-step whenever the device is unrecognised, which for a freshly
 * created test user it always is. Walking the challenge here — rather than
 * letting tests reach past it — keeps them exercising the flow real clients
 * use, while the one-time code is re-stamped to a known value so no test has
 * to scrape an inbox or an SMS log.
 */
function signIn(User $user, string $password = 'password', ?string $deviceId = null): string
{
    $payload = array_filter([
        'email' => $user->email,
        'password' => $password,
        'device_id' => $deviceId,
    ]);

    $response = test()->postJson('/api/v1/auth/login', $payload);

    // A bound device skips the challenge entirely.
    if ($response->status() === 200) {
        return $response->json('token');
    }

    $response->assertStatus(202);

    $challenge = LoginChallenge::findOrFail($response->json('challenge.id'));
    $challenge->code_hash = Hash::make('123456');
    $challenge->save();

    return test()->postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $challenge->id,
        'code' => '123456',
    ])->assertOk()->json('token');
}
