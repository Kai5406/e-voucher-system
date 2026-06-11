<?php

use App\Models\District;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
