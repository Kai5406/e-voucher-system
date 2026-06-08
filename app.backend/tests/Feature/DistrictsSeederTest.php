<?php

use App\Models\District;
use Database\Seeders\DistrictsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('districts seeder loads all 28 Malawi districts from the CSV', function () {
    $this->seed(DistrictsSeeder::class);

    expect(District::count())->toBe(28);

    $ll = District::where('code', 'LL')->first();
    expect($ll)->not->toBeNull()
        ->and($ll->name)->toBe('Lilongwe')
        ->and($ll->vote_code)->toBe('911');

    $blk = District::where('code', 'BLK')->first();
    expect($blk?->name)->toBe('Balaka')
        ->and($blk?->vote_code)->toBe('901');
});

test('districts seeder is idempotent (re-run keeps row count + same UUIDs)', function () {
    $this->seed(DistrictsSeeder::class);
    $first = District::orderBy('code')->get(['id', 'code', 'vote_code'])->keyBy('code');

    $this->seed(DistrictsSeeder::class);
    $second = District::orderBy('code')->get(['id', 'code', 'vote_code'])->keyBy('code');

    expect($second->count())->toBe($first->count());
    foreach ($first as $code => $row) {
        expect($second[$code]->id)->toBe($row->id);
        expect($second[$code]->vote_code)->toBe($row->vote_code);
    }
});
