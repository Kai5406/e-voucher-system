<?php

use App\Jobs\RunImportBatch;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use App\Models\Role;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * The upload, through the real route.
 *
 * Every other import test calls ImportService directly, so nothing noticed
 * that the console posted `mode=DRY_RUN` while the enum only knows
 * `dry_run`. Every upload from the Roster page was refused with a 422 and
 * PMU's list was never loaded on the live server.
 */
beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    Queue::fake();
});

function importer(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

function rosterUpload(): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        'Final Balaka Data for upload.xlsx',
        file_get_contents(base_path('tests/Fixtures/beneficiary_roster.xlsx')),
    );
}

it('accepts the mode the way the enum spells it', function (string $mode, string $stored) {
    actingAs(importer())
        ->post('/api/v1/imports', [
            'file' => rosterUpload(),
            'type' => 'beneficiary_roster',
            'mode' => $mode,
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.mode', $stored)
        ->assertJsonPath('data.status', 'queued');

    Queue::assertPushed(RunImportBatch::class);
})->with([
    'lower case, as the enum has it' => ['dry_run', 'dry_run'],
    'upper case, as the console sent it' => ['DRY_RUN', 'dry_run'],
    'commit, upper case' => ['COMMIT', 'commit'],
]);

it('still refuses a mode that does not exist', function () {
    actingAs(importer())
        ->post('/api/v1/imports', [
            'file' => rosterUpload(),
            'type' => 'beneficiary_roster',
            'mode' => 'maybe',
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mode');
});
