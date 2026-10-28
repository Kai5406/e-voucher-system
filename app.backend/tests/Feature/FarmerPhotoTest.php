<?php

use App\Models\Farmer;
use App\Models\Role;
use App\Models\User;
use App\Services\FarmerPhotoService;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| The photograph that backs up the fingerprint
|--------------------------------------------------------------------------
| PMU asked for a picture of the beneficiary in October 2026, to settle the
| cases a fingerprint cannot: a worn fingertip, a disputed hand-over, an audit
| months later with nobody left who was there.
|
| What these tests are really protecting is the two decisions around it. The
| bytes must not be in the database, and the image must not be readable by
| everybody who can read a name. Both are easy to undo by accident, and
| neither failure makes anything break — which is exactly why they are tested
| rather than trusted.
*/

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    // A real directory would leave portraits of test people on the disk of
    // whoever ran the suite.
    Storage::fake(FarmerPhotoService::DISK);
});

function photoUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function photoFarmer(): Farmer
{
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Portrait Test Club',
        'type' => 'CLUB',
    ]));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Tadala Mwale',
        'national_id' => 'QRS441BC',
        'phone' => '0888222333',
        'gender' => 'F',
        'age' => 37,
        'household_size' => 5,
    ]);
}

/**
 * A passport-shaped JPEG, the size and shape the handset produces.
 *
 * `UploadedFile::fake()->image()` writes a real image through GD, so the
 * `dimensions` and `mimetypes` rules are being tested against a real file
 * rather than a named blob.
 */
function passportPhoto(string $name = 'portrait.jpg', int $w = 240, int $h = 320): UploadedFile
{
    return UploadedFile::fake()->image($name, $w, $h);
}

/*
|--------------------------------------------------------------------------
| Capturing one
|--------------------------------------------------------------------------
*/

it('stores a portrait and records its size and hash', function () {
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated()
        ->assertJsonPath('data.has_photo', true);

    $farmer->refresh();

    expect($farmer->photo_path)->toStartWith(FarmerPhotoService::PREFIX.'/')
        ->and($farmer->photo_bytes)->toBeGreaterThan(0)
        ->and($farmer->photo_sha256)->toHaveLength(64)
        ->and($farmer->photo_captured_at)->not->toBeNull();

    Storage::disk(FarmerPhotoService::DISK)->assertExists($farmer->photo_path);
});

it('keeps the image out of the database', function () {
    // The point of the whole design. A face embedded in a beneficiary row
    // travels wherever that row travels — exports, logs, a spreadsheet on
    // somebody's laptop — and `pg_dump` of a table full of portraits is not a
    // backup anybody will test.
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    $row = (array) \DB::table('farmers')->where('id', $farmer->id)->first();

    foreach ($row as $column => $value) {
        expect(is_string($value) && strlen($value) > 2048)->toBeFalse(
            "farmers.{$column} is holding something image-sized"
        );
    }

    expect($row['photo_path'])->toBeString();
});

it('never puts the photograph in the farmer payload', function () {
    $farmer = photoFarmer();
    $officer = photoUser('officer');

    actingAs($officer, 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    $shown = actingAs($officer, 'sanctum')
        ->getJson("/api/v1/farmers/{$farmer->id}")
        ->assertOk();

    // That there IS one, yes. Where it is, no: the path would leak the
    // server's storage layout to everybody who can read a beneficiary.
    expect($shown->json('data.has_photo'))->toBeTrue()
        ->and($shown->json('data'))->not->toHaveKey('photo_path')
        ->and($shown->json('data'))->not->toHaveKey('photo_sha256');
});

it('replaces the photograph rather than keeping both', function () {
    // One photograph per beneficiary. Portraits of real people accumulating
    // in a directory nobody lists is how a leak happens quietly.
    $farmer = photoFarmer();
    $officer = photoUser('officer');

    actingAs($officer, 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto('first.jpg')])
        ->assertCreated();
    $first = $farmer->fresh()->photo_path;

    actingAs($officer, 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto('second.jpg')])
        ->assertCreated();
    $second = $farmer->fresh()->photo_path;

    expect($second)->not->toBe($first);
    Storage::disk(FarmerPhotoService::DISK)->assertMissing($first);
    Storage::disk(FarmerPhotoService::DISK)->assertExists($second);
});

it('records when the shutter fired, not when the server heard about it', function () {
    // An offline handset syncs days later. A photograph timestamped at the
    // sync would put every enrolment from a week in the field at one moment.
    $farmer = photoFarmer();
    $shutter = now()->subDays(3)->startOfSecond();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", [
            'photo' => passportPhoto(),
            'captured_at' => $shutter->toIso8601String(),
        ])
        ->assertCreated();

    expect($farmer->fresh()->photo_captured_at->startOfSecond()->eq($shutter))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| What is not a portrait
|--------------------------------------------------------------------------
*/

it('refuses a full picture that was never cropped', function () {
    // The handset crops to a passport shape before sending. Something arriving
    // at camera resolution is a gallery photograph, a screenshot, or a bug —
    // and the place to find that out is here, not in a reviewer's face six
    // months later.
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", [
            'photo' => passportPhoto('huge.jpg', 3000, 4000),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('photo');
});

it('refuses a file that is not a JPEG', function () {
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", [
            'photo' => UploadedFile::fake()->create('notes.pdf', 40, 'application/pdf'),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('photo');
});

/*
|--------------------------------------------------------------------------
| Who may see a face
|--------------------------------------------------------------------------
*/

it('serves the image to somebody granted farmers.view_photo', function () {
    $farmer = photoFarmer();
    $officer = photoUser('officer');

    actingAs($officer, 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    $response = actingAs($officer, 'sanctum')
        ->get("/api/v1/farmers/{$farmer->id}/photo")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    // Never by a shared cache. A proxy holding beneficiaries' faces is a copy
    // nobody is managing.
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses the image to a dealer, who can read no beneficiary record at all', function () {
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    actingAs(photoUser('dealer'), 'sanctum')
        ->get("/api/v1/farmers/{$farmer->id}/photo")
        ->assertForbidden();
});

it('refuses a dealer who tries to capture one', function () {
    $farmer = photoFarmer();

    actingAs(photoUser('dealer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertForbidden();
});

it('lets an M&E user see a photograph but not take one', function () {
    // Most of what the photograph is for: an observer checking that an
    // enrolment is a real person.
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    actingAs(photoUser('mne'), 'sanctum')
        ->get("/api/v1/farmers/{$farmer->id}/photo")
        ->assertOk();

    actingAs(photoUser('mne'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertForbidden();
});

it('says plainly when there is no photograph rather than serving nothing', function () {
    $farmer = photoFarmer();

    actingAs(photoUser('officer'), 'sanctum')
        ->get("/api/v1/farmers/{$farmer->id}/photo")
        ->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Forgetting one
|--------------------------------------------------------------------------
*/

it('forgets a photograph taken of the wrong person, file and all', function () {
    // A picture of the wrong person is worse than none, because somebody will
    // trust it.
    $farmer = photoFarmer();
    $officer = photoUser('officer');

    actingAs($officer, 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();
    $path = $farmer->fresh()->photo_path;

    actingAs($officer, 'sanctum')
        ->delete("/api/v1/farmers/{$farmer->id}/photo")
        ->assertOk()
        ->assertJsonPath('data.has_photo', false);

    $farmer->refresh();

    expect($farmer->photo_path)->toBeNull()
        ->and($farmer->photo_sha256)->toBeNull();

    Storage::disk(FarmerPhotoService::DISK)->assertMissing($path);
});

/*
|--------------------------------------------------------------------------
| Noticing a damaged file
|--------------------------------------------------------------------------
*/

it('can tell that a stored photograph has been swapped', function () {
    // The hash is what makes a truncated or substituted image discoverable
    // before somebody relies on it, rather than after.
    $farmer = photoFarmer();
    $photos = new FarmerPhotoService;

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    expect($photos->intact($farmer->fresh()))->toBeTrue();

    Storage::disk(FarmerPhotoService::DISK)->put($farmer->fresh()->photo_path, 'not the same bytes');

    expect($photos->intact($farmer->fresh()))->toBeFalse();
});

it('reports a row whose file has gone as no photograph, not as a crash', function () {
    $farmer = photoFarmer();
    $photos = new FarmerPhotoService;

    actingAs(photoUser('officer'), 'sanctum')
        ->post("/api/v1/farmers/{$farmer->id}/photo", ['photo' => passportPhoto()])
        ->assertCreated();

    Storage::disk(FarmerPhotoService::DISK)->delete($farmer->fresh()->photo_path);

    expect($photos->read($farmer->fresh()))->toBeNull()
        ->and($photos->intact($farmer->fresh()))->toBeNull();

    actingAs(photoUser('officer'), 'sanctum')
        ->get("/api/v1/farmers/{$farmer->id}/photo")
        ->assertNotFound();
});
