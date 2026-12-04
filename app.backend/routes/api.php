<?php

use App\Http\Controllers\Api\V1\AdminUnits\DistrictController as AdminDistrictController;
use App\Http\Controllers\Api\V1\AdminUnits\EpaController;
use App\Http\Controllers\Api\V1\AdminUnits\GvhController;
use App\Http\Controllers\Api\V1\AdminUnits\RegionController;
use App\Http\Controllers\Api\V1\AdminUnits\SectionController;
use App\Http\Controllers\Api\V1\AdminUnits\TaController;
use App\Http\Controllers\Api\V1\AdminUnits\VillageController;
use App\Http\Controllers\Api\V1\AgroDealerController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\DistrictController;
use App\Http\Controllers\Api\V1\FarmerController;
use App\Http\Controllers\Api\V1\FarmerFingerprintController;
use App\Http\Controllers\Api\V1\FarmerPhotoController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\IdentityVerificationController;
use App\Http\Controllers\Api\V1\ImportBatchController;
use App\Http\Controllers\Api\V1\LocationLookupController;
use App\Http\Controllers\Api\V1\MessageTemplateController;
use App\Http\Controllers\Api\V1\OfficeController;
use App\Http\Controllers\Api\V1\OutboxController;
use App\Http\Controllers\Api\V1\PackageController;
use App\Http\Controllers\Api\V1\PermissionMatrixController;
use App\Http\Controllers\Api\V1\RecaptureController;
use App\Http\Controllers\Api\V1\RedemptionController;
use App\Http\Controllers\Api\V1\RemoteCaptureController;
use App\Http\Controllers\Api\V1\RemoteVerifyController;
use App\Http\Controllers\Api\V1\ReportsController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\RosterController;
use App\Http\Controllers\Api\V1\RosterReconcileController;
use App\Http\Controllers\Api\V1\SeasonController;
use App\Http\Controllers\Api\V1\SmsLogController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Controllers\Api\V1\VoucherController;
use App\Http\Controllers\Api\V1\VoucherNumberingController;
use App\Http\Controllers\Api\V1\VoucherSheetController;
use App\Http\Controllers\Webhooks\SmsDeliveryWebhookController;
use App\Models\ExtensionPlanningArea;
use App\Models\GroupVillageHead;
use App\Models\Role;
use App\Models\TraditionalAuthority;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// Route-bind the short slug names — Laravel can't infer the model from
// `{epa}`/`{ta}`/`{gvh}` because the camel-cased class names don't match.
Route::bind('epa', fn (string $value): ExtensionPlanningArea => ExtensionPlanningArea::query()->findOrFail($value));
Route::bind('ta', fn (string $value): TraditionalAuthority => TraditionalAuthority::query()->findOrFail($value));
Route::bind('gvh', fn (string $value): GroupVillageHead => GroupVillageHead::query()->findOrFail($value));

// People are shared between offices, so `{user}` has no automatic filter. An
// office can only open, change or remove its own people.
Route::bind('user', fn (string $value): User => User::query()->inCurrentOffice()->findOrFail($value));

// Roles are per office and have no automatic filter (see App\Models\Role).
Route::bind('role', fn (string $value): Role => Role::query()->inCurrentOffice()->findOrFail($value));

/*
 * SMS delivery receipts (DLR) — one endpoint for every gateway.
 *
 * Unauthenticated by necessity: providers post from their own infrastructure
 * with no credential we can pre-share. Safe because a receipt can only move the
 * delivery state of a message ID we already issued; unknown IDs are logged and
 * discarded. Throttled so a misbehaving provider retry-storm cannot be used to
 * hammer the database.
 */
Route::post('webhooks/sms/{gateway?}', [SmsDeliveryWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('webhooks.sms-dlr');

/*
 * All authenticated routes are gated by Spatie `permission:X` middleware.
 * The `admin` role is the super-role via Gate::before in AppServiceProvider,
 * so admins pass every check without explicit grants. Default grants for
 * seeded officer/dealer/mne roles live in PermissionsService::DEFAULT_GRANTS.
 *
 * /vouchers/lookup is registered BEFORE the vouchers resource so it wins
 * over /vouchers/{voucher}.
 */
Route::prefix('v1')->group(function () {
    // A donor's logo, public like a letterhead: <img> tags and the office
    // picker load it without a sign-in.
    Route::get('brand/{office}/donor-logo', [BrandController::class, 'logo'])
        ->name('brand.donor-logo')
        ->middleware('throttle:120,1');

    // Sign-in is a two-step flow whenever the device is unrecognised:
    // `login` answers 202 with a challenge instead of a token, and the token
    // is only minted by `login/verify`. Throttled hard — these are the only
    // unauthenticated write endpoints in the API, and verify is the step an
    // attacker holding a stolen password would grind.
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('auth/login', [AuthController::class, 'login']);
        Route::post('auth/login/verify', [AuthController::class, 'verifyChallenge']);
        Route::post('auth/login/resend', [AuthController::class, 'resendChallenge']);
        // Answer the same challenge a different way, without retyping the
        // password. The challenge id carries the half-finished sign-in, and
        // whether the chosen channel is usable is decided on the server.
        Route::post('auth/login/channel', [AuthController::class, 'switchChannel']);
    });

    // Signed in, office not needed: a person in two offices reaches these
    // before choosing one, and can always sign out.
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/offices', [OfficeController::class, 'index']);
        Route::post('auth/office', [OfficeController::class, 'choose']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
    });

    Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/me/working-district', [AuthController::class, 'claimWorkingDistrict']);
        Route::patch('auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('auth/change-password', [AuthController::class, 'changePassword']);

        // The office's look. Everyone signed in reads it; changing it is its
        // own grant, admins by default.
        Route::get('office/brand', [BrandController::class, 'show']);
        Route::middleware('permission:office.update')->group(function () {
            Route::put('office/brand', [BrandController::class, 'update']);
            Route::post('office/brand/logo', [BrandController::class, 'uploadLogo']);
            Route::delete('office/brand/logo', [BrandController::class, 'removeLogo']);
        });

        // Second-factor settings. Not permission-gated: these act on the
        // caller's own account only, and a user who could not manage their
        // own second factor would have to ask an administrator to do it for
        // them — which defeats the point of it being a second factor.
        Route::get('auth/two-factor', [AuthController::class, 'twoFactorStatus']);
        Route::post('auth/two-factor/authenticator', [AuthController::class, 'startTotpEnrolment']);
        Route::post('auth/two-factor/authenticator/confirm', [AuthController::class, 'confirmTotpEnrolment']);
        Route::delete('auth/two-factor/authenticator', [AuthController::class, 'disableTotp']);
        Route::post('auth/two-factor/recovery-codes', [AuthController::class, 'regenerateRecoveryCodes']);

        // ── Districts (read-only reference) ─────────────────────────────
        // Lives outside the permission-gated module groups: any authenticated
        // user filling a form needs to pick a district.
        Route::get('districts', [DistrictController::class, 'index']);

        // ── Admin units lookup (read-only cascade) ──────────────────────
        // Drives the cascading-dropdown widget shared by Group/Farmer/Dealer
        // forms. Gated by `locations.view` (granted to officer/dealer/mne
        // out of the box).
        Route::middleware('permission:locations.view')->prefix('locations')->group(function () {
            Route::get('regions', [LocationLookupController::class, 'regions']);
            Route::get('districts', [LocationLookupController::class, 'districts']);
            Route::get('epas', [LocationLookupController::class, 'epas']);
            Route::get('tas', [LocationLookupController::class, 'tas']);
            Route::get('gvhs', [LocationLookupController::class, 'gvhs']);
            Route::get('villages', [LocationLookupController::class, 'villages']);
            Route::get('sections', [LocationLookupController::class, 'sections']);
            Route::get('sections-for-village', [LocationLookupController::class, 'sectionsForVillage']);

            // Bulk mirror for the field apps: the whole tree in one response,
            // `?since=` for deltas, ETagged so an up-to-date device gets a 304.
            // Throttled because a full build is ~16k rows — a device loops on
            // this only when it is genuinely behind, never in normal use.
            Route::get('sync', [LocationLookupController::class, 'sync'])
                ->middleware('throttle:20,1');
        });

        // ── Admin units CRUD ───────────────────────────────────────────
        // Full-fat admin for the reference tree: Region → District → EPA →
        // (TA → GVH → Village) + Section, with section_village pivot.
        // Reads are open to anyone with `locations.view`; writes require
        // `locations.update`. Admins curate this data; rolling back a bad
        // edit is just a re-run of `db:seed --class=AdminUnitsSeeder`.
        Route::middleware('permission:locations.view')->prefix('admin-units')->group(function () {
            Route::get('regions', [RegionController::class, 'index']);
            Route::get('regions/{region}', [RegionController::class, 'show']);
            Route::get('districts', [AdminDistrictController::class, 'index']);
            Route::get('districts/{district}', [AdminDistrictController::class, 'show']);
            Route::get('epas', [EpaController::class, 'index']);
            Route::get('epas/{epa}', [EpaController::class, 'show']);
            Route::get('tas', [TaController::class, 'index']);
            Route::get('tas/{ta}', [TaController::class, 'show']);
            Route::get('gvhs', [GvhController::class, 'index']);
            Route::get('gvhs/{gvh}', [GvhController::class, 'show']);
            Route::get('villages', [VillageController::class, 'index']);
            Route::get('villages/{village}', [VillageController::class, 'show']);
            Route::get('sections', [SectionController::class, 'index']);
            Route::get('sections/{section}', [SectionController::class, 'show']);
        });
        Route::middleware('permission:locations.update')->prefix('admin-units')->group(function () {
            Route::post('regions', [RegionController::class, 'store']);
            Route::put('regions/{region}', [RegionController::class, 'update']);
            Route::patch('regions/{region}', [RegionController::class, 'update']);
            Route::delete('regions/{region}', [RegionController::class, 'destroy']);

            Route::post('districts', [AdminDistrictController::class, 'store']);
            Route::put('districts/{district}', [AdminDistrictController::class, 'update']);
            Route::patch('districts/{district}', [AdminDistrictController::class, 'update']);
            Route::delete('districts/{district}', [AdminDistrictController::class, 'destroy']);

            Route::post('epas', [EpaController::class, 'store']);
            Route::put('epas/{epa}', [EpaController::class, 'update']);
            Route::patch('epas/{epa}', [EpaController::class, 'update']);
            Route::delete('epas/{epa}', [EpaController::class, 'destroy']);

            Route::post('tas', [TaController::class, 'store']);
            Route::put('tas/{ta}', [TaController::class, 'update']);
            Route::patch('tas/{ta}', [TaController::class, 'update']);
            Route::delete('tas/{ta}', [TaController::class, 'destroy']);

            Route::post('gvhs', [GvhController::class, 'store']);
            Route::put('gvhs/{gvh}', [GvhController::class, 'update']);
            Route::patch('gvhs/{gvh}', [GvhController::class, 'update']);
            Route::delete('gvhs/{gvh}', [GvhController::class, 'destroy']);

            Route::post('villages', [VillageController::class, 'store']);
            Route::put('villages/{village}', [VillageController::class, 'update']);
            Route::patch('villages/{village}', [VillageController::class, 'update']);
            Route::delete('villages/{village}', [VillageController::class, 'destroy']);

            Route::post('sections', [SectionController::class, 'store']);
            Route::put('sections/{section}', [SectionController::class, 'update']);
            Route::patch('sections/{section}', [SectionController::class, 'update']);
            Route::delete('sections/{section}', [SectionController::class, 'destroy']);
        });

        // ── Groups ──────────────────────────────────────────────────────
        // Export route MUST be registered before `groups/{group}` so the
        // literal `export` segment isn't swallowed as a model-binding.
        //
        // Create, delete and export each have their own grant (2026-11-16).
        // Until then all three rode on view/update, so the "Create groups"
        // and "Delete groups" boxes in the role matrix did nothing, and
        // anybody who could read the list could download it.
        Route::get('groups/export', [GroupController::class, 'export'])
            ->middleware('permission:groups.export');
        Route::middleware('permission:groups.view')->group(function () {
            Route::get('groups', [GroupController::class, 'index']);
            Route::get('groups/{group}', [GroupController::class, 'show']);
        });
        Route::post('groups', [GroupController::class, 'store'])
            ->middleware('permission:groups.create');
        Route::middleware('permission:groups.update')->group(function () {
            Route::put('groups/{group}', [GroupController::class, 'update']);
            Route::patch('groups/{group}', [GroupController::class, 'update']);
        });
        Route::delete('groups/{group}', [GroupController::class, 'destroy'])
            ->middleware('permission:groups.delete');
        Route::post('groups/{group}/validate', [GroupController::class, 'validateGroup'])
            ->middleware('permission:groups.validate');

        // ── Farmers ─────────────────────────────────────────────────────
        // Create, delete and export have their own grants, as for groups.
        Route::get('farmers/export', [FarmerController::class, 'export'])
            ->middleware('permission:farmers.export');
        Route::middleware('permission:farmers.view')->group(function () {
            Route::get('farmers', [FarmerController::class, 'index']);
            Route::get('farmers/{farmer}', [FarmerController::class, 'show']);
        });
        Route::post('farmers', [FarmerController::class, 'store'])
            ->middleware('permission:farmers.create');
        Route::middleware('permission:farmers.update')->group(function () {
            Route::put('farmers/{farmer}', [FarmerController::class, 'update']);
            Route::patch('farmers/{farmer}', [FarmerController::class, 'update']);
        });
        Route::delete('farmers/{farmer}', [FarmerController::class, 'destroy'])
            ->middleware('permission:farmers.delete');
        // Bulk routes MUST come before the parameterised single-farmer route
        // — otherwise `bulk` is resolved as a {farmer} model binding and 404s.
        Route::post('farmers/bulk/validation', [FarmerController::class, 'bulkValidate'])
            ->middleware('permission:farmers.validate');
        Route::post('farmers/bulk/delete', [FarmerController::class, 'bulkDelete'])
            ->middleware('permission:farmers.delete');
        Route::post('farmers/{farmer}/validation', [FarmerController::class, 'changeValidation'])
            ->middleware('permission:farmers.validate');

        // Controlled recapture (2026-11-18): the office allows parts of a
        // verified record to be redone; the phone or the desk redoes them on
        // the same farmer, and each change is kept. See RecaptureService.
        Route::get('farmers/{farmer}/recaptures', [RecaptureController::class, 'show'])
            ->middleware('permission:farmers.view');
        Route::post('farmers/{farmer}/recapture-permits', [RecaptureController::class, 'grant'])
            ->middleware('permission:farmers.allow_recapture');
        Route::post('recapture-permits/{permit}/revoke', [RecaptureController::class, 'revoke'])
            ->middleware('permission:farmers.allow_recapture');
        Route::post('farmers/{farmer}/recapture', [RecaptureController::class, 'details'])
            ->middleware('permission:farmers.create');
        // Started by the officer in the field: the same grant as verifying.
        Route::post('farmers/{farmer}/recapture-permits/field', [RecaptureController::class, 'startInField'])
            ->middleware('permission:farmers.create');

        // "Restore my work": what this officer verified, back onto a phone
        // that lost its data. Only their own records.
        Route::get('verification/my-records', [VerificationController::class, 'myRecords'])
            ->middleware('permission:farmers.create');

        // Fingerprints. None of these return a template; see
        // FarmerFingerprintController. The list of fingers is behind
        // farmers.view because it is a label lookup, not beneficiary data.
        Route::get('fingers', [FarmerFingerprintController::class, 'fingers'])
            ->middleware('permission:farmers.view');
        Route::get('farmers/{farmer}/fingerprints', [FarmerFingerprintController::class, 'index'])
            ->middleware('permission:farmers.view');
        // Removing a finger already on file is a recapture, and only a system
        // administrator may allow one. Replacing a finger through `store` is
        // held to the same grant in BiometricService.
        Route::delete('farmers/{farmer}/fingerprints/{finger}', [FarmerFingerprintController::class, 'destroy'])
            ->middleware('permission:farmers.recapture_biometrics');
        Route::middleware('permission:farmers.enrol_biometrics')->group(function () {
            Route::post('farmers/{farmer}/fingerprints', [FarmerFingerprintController::class, 'store']);
            // The console's Save button: every finger read at the desk,
            // stored together or not at all.
            Route::post('farmers/{farmer}/fingerprints/set', [FarmerFingerprintController::class, 'storeSet']);

            // The photograph that backs up the fingerprint. Taking it is part
            // of the same act of enrolment, so it is the same grant.
            Route::post('farmers/{farmer}/photo', [FarmerPhotoController::class, 'store']);
            Route::delete('farmers/{farmer}/photo', [FarmerPhotoController::class, 'destroy']);

            // "Send to PC": a handset hands the fingerprint step to a paired
            // PC. Same grant at both ends - each is taking fingerprints.
            // See RemoteCaptureService.
            Route::get('remote-capture/station', [RemoteCaptureController::class, 'station']);
            Route::post('remote-capture/station', [RemoteCaptureController::class, 'open']);
            Route::post('remote-capture/stations/{station}/close', [RemoteCaptureController::class, 'close']);
            Route::get('remote-capture/stations/{station}/waiting', [RemoteCaptureController::class, 'waiting']);
            Route::post('remote-capture/requests/{remoteRequest}/complete', [RemoteCaptureController::class, 'complete']);
            Route::post('remote-capture/pair', [RemoteCaptureController::class, 'pair'])
                ->middleware('throttle:10,1');
            Route::post('remote-capture/requests', [RemoteCaptureController::class, 'store']);
            Route::get('remote-capture/requests/{remoteRequest}', [RemoteCaptureController::class, 'show']);
            Route::post('remote-capture/requests/{remoteRequest}/cancel', [RemoteCaptureController::class, 'cancel']);
        });

        // Reading one is NOT farmers.view. A name, a village and a phone
        // number are programme data; a photograph of a named person is a
        // different kind of thing, and somebody who needs the first does not
        // automatically need the second. Served through the API rather than
        // from a public directory so that every read passes this check and
        // lands in the access log.
        Route::get('farmers/{farmer}/photo', [FarmerPhotoController::class, 'show'])
            ->middleware('permission:farmers.view_photo');

        // The one route that returns a template, for one claimed beneficiary.
        //
        // POST, not GET, although it reads: the national ID belongs in a body
        // rather than in a URL that lands in access logs, proxy caches and
        // browser history.
        //
        // Throttled hard. A counter verifies one person at a time and twenty a
        // minute is a brisk queue; anything faster is somebody working through
        // a list of IDs, and the audit log will show it.
        Route::post('verify/identity', [IdentityVerificationController::class, 'show'])
            ->middleware(['permission:farmers.verify_identity', 'throttle:20,1']);

        // ── Voucher numbering ───────────────────────────────────────────
        //
        // Everything destructive here is dry-run-first, like the roster
        // import: `dry_run` defaults to true, so the easy call is the safe
        // one and a caller has to ask for a write.
        Route::get('voucher-numbering', [VoucherNumberingController::class, 'show'])
            ->middleware('permission:voucher_numbering.view');
        Route::get('voucher-numbering/runs', [VoucherNumberingController::class, 'runs'])
            ->middleware('permission:voucher_numbering.view');
        Route::get('voucher-numbering/runs/{recalibration}', [VoucherNumberingController::class, 'runShow'])
            ->middleware('permission:voucher_numbering.view');

        Route::post('voucher-numbering/format', [VoucherNumberingController::class, 'setFormat'])
            ->middleware('permission:voucher_numbering.set_format');
        Route::post('voucher-numbering/generate', [VoucherNumberingController::class, 'generate'])
            ->middleware('permission:voucher_numbering.generate');

        // Renumbering existing vouchers. Separate permission, granted to
        // nobody by default, and throttled: a run walks every voucher in
        // scope and re-seals every QR payload, so this is not an endpoint to
        // let anybody hammer.
        Route::post('voucher-numbering/recalibrate', [VoucherNumberingController::class, 'recalibrate'])
            ->middleware(['permission:voucher_numbering.recalibrate', 'throttle:10,1']);

        // ── The printed per-FO voucher sheet ────────────────────────────
        //
        // The backup channel for telling a beneficiary their number, since the
        // programme expects never to get an SMS gateway. Reading a sheet on
        // screen and printing one are different permissions: the printed copy
        // is the one that leaves the building.
        //
        // `prints` is registered before `{foCode}` or an FO called "prints"
        // would never be reachable.
        Route::get('voucher-sheets', [VoucherSheetController::class, 'index'])
            ->middleware('permission:voucher_numbering.view');
        Route::get('voucher-sheets/prints', [VoucherSheetController::class, 'prints'])
            ->middleware('permission:voucher_numbering.view');
        Route::get('voucher-sheets/{foCode}', [VoucherSheetController::class, 'show'])
            ->middleware('permission:voucher_numbering.view');

        // Throttled as well as permissioned. Each call renders a PDF of a
        // whole FO and writes a print record; nobody has a reason to ask for
        // forty of them a minute, and if they do it is worth slowing down.
        Route::get('voucher-sheets/{foCode}/pdf', [VoucherSheetController::class, 'pdf'])
            ->middleware(['permission:voucher_numbering.print_sheet', 'throttle:20,1']);

        // ── Seasons ─────────────────────────────────────────────────────
        Route::middleware('permission:seasons.view')->group(function () {
            Route::get('seasons', [SeasonController::class, 'index']);
            Route::get('seasons/{season}', [SeasonController::class, 'show']);
        });
        Route::middleware('permission:seasons.update')->group(function () {
            Route::post('seasons', [SeasonController::class, 'store']);
            Route::put('seasons/{season}', [SeasonController::class, 'update']);
            Route::patch('seasons/{season}', [SeasonController::class, 'update']);
            Route::delete('seasons/{season}', [SeasonController::class, 'destroy']);
        });

        // ── Packages ────────────────────────────────────────────────────
        Route::middleware('permission:packages.view')->group(function () {
            Route::get('packages', [PackageController::class, 'index']);
            Route::get('packages/{package}', [PackageController::class, 'show']);
        });
        Route::middleware('permission:packages.update')->group(function () {
            Route::post('packages', [PackageController::class, 'store']);
            Route::put('packages/{package}', [PackageController::class, 'update']);
            Route::patch('packages/{package}', [PackageController::class, 'update']);
            Route::delete('packages/{package}', [PackageController::class, 'destroy']);
        });

        // ── Vouchers ────────────────────────────────────────────────────
        // Throttled, unlike the other reads. Lookup takes a voucher code and
        // returns the beneficiary's name, phone and village — everything a
        // dealer needs to verify the person at the counter. Codes are random
        // but only 36^6, so across a national issue a blind guess lands on a
        // real voucher often enough to scrape the register from one dealer
        // account. A genuine counter does a handful of lookups an hour.
        Route::get('vouchers/lookup', [VoucherController::class, 'lookup'])
            ->middleware(['permission:vouchers.view', 'throttle:30,1']);
        Route::get('vouchers/export', [VoucherController::class, 'export'])
            ->middleware('permission:vouchers.export');
        Route::get('dealer/dashboard', [VoucherController::class, 'dealerDashboard'])
            ->middleware('permission:redemptions.create');
        Route::get('dealer/redemptions', [VoucherController::class, 'dealerRedemptions'])
            ->middleware('permission:redemptions.create');
        Route::get('dealer/beneficiaries', [VoucherController::class, 'dealerBeneficiaries'])
            ->middleware('permission:redemptions.create');
        // A beneficiary's photo, for the counter that served them and no
        // one else: narrower than farmers.view_photo, which dealers lack.
        Route::get('dealer/beneficiaries/{farmer}/photo', [VoucherController::class, 'dealerBeneficiaryPhoto'])
            ->middleware('permission:redemptions.create');
        Route::middleware('permission:vouchers.view')->group(function () {
            Route::get('vouchers', [VoucherController::class, 'index']);
            Route::get('vouchers/{voucher}', [VoucherController::class, 'show']);
        });
        Route::post('vouchers', [VoucherController::class, 'store'])
            ->middleware('permission:vouchers.allocate');
        // Whole-group allocation. Same permission as a single issue — it is the
        // same act repeated, and the response reports per farmer what it did.
        // Registered before the parameterised routes so `bulk` is not swallowed
        // as a model binding.
        Route::post('vouchers/bulk', [VoucherController::class, 'bulkStore'])
            ->middleware('permission:vouchers.allocate');
        Route::post('vouchers/{voucher}/cancel', [VoucherController::class, 'cancel'])
            ->middleware('permission:vouchers.cancel');
        Route::post('vouchers/{voucher}/pin', [VoucherController::class, 'resetPin'])
            ->middleware(['permission:vouchers.reset_pin', 'throttle:20,1']);
        Route::delete('vouchers/{voucher}', [VoucherController::class, 'destroy'])
            ->middleware('permission:vouchers.delete');

        // ── Agro-dealers ────────────────────────────────────────────────
        Route::get('agro-dealers/export', [AgroDealerController::class, 'export'])
            ->middleware('permission:dealers.export');
        Route::middleware('permission:dealers.view')->group(function () {
            Route::get('agro-dealers', [AgroDealerController::class, 'index']);
            Route::get('agro-dealers/{agroDealer}', [AgroDealerController::class, 'show']);
        });
        Route::middleware('permission:dealers.update')->group(function () {
            Route::post('agro-dealers', [AgroDealerController::class, 'store']);
            Route::put('agro-dealers/{agroDealer}', [AgroDealerController::class, 'update']);
            Route::patch('agro-dealers/{agroDealer}', [AgroDealerController::class, 'update']);
            Route::delete('agro-dealers/{agroDealer}', [AgroDealerController::class, 'destroy']);
        });

        // ── Agro-dealers (companies) over the selling points ────────────
        // Same grants as the selling points: whoever keeps one list keeps
        // the other.
        Route::get('suppliers', [SupplierController::class, 'index'])->middleware('permission:dealers.view');
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('permission:dealers.view');
        Route::middleware('permission:dealers.update')->group(function () {
            Route::post('suppliers', [SupplierController::class, 'store']);
            Route::put('suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy']);
        });

        // ── Redemptions ────────────────────────────────────────────────
        // How much proof the counter must have. The read sits behind
        // `redemptions.create` as well as `.view` because the dealer app has
        // to know what will be demanded of it before it asks a farmer for
        // anything, and a dealer does not hold `.view`.
        Route::get('redemptions/verification-policy', [RedemptionController::class, 'verificationPolicy'])
            ->middleware('permission:redemptions.view|redemptions.create');
        Route::put('redemptions/verification-policy', [RedemptionController::class, 'setVerificationPolicy'])
            ->middleware('permission:redemptions.update');
        Route::put('redemptions/pin-required', [RedemptionController::class, 'setPinRequired'])
            ->middleware('permission:redemptions.update');
        Route::put('redemptions/pairs-together', [RedemptionController::class, 'setPairsTogether'])
            ->middleware('permission:redemptions.update');
        Route::post('redemptions/pair-check', [RedemptionController::class, 'pairCheck'])
            ->middleware(['permission:redemptions.create', 'throttle:20,1']);
        Route::post('redemptions', [RedemptionController::class, 'store'])
            ->middleware('permission:redemptions.create');

        // "Send to PC" for the counter: the phone's scanner has failed, so a
        // paired PC checks the person collecting. See RemoteVerifyController.
        Route::middleware('permission:redemptions.create')->group(function () {
            Route::get('remote-verify/station', [RemoteVerifyController::class, 'station']);
            Route::post('remote-verify/station', [RemoteVerifyController::class, 'open']);
            Route::post('remote-verify/stations/{station}/close', [RemoteVerifyController::class, 'close']);
            Route::get('remote-verify/stations/{station}/waiting', [RemoteVerifyController::class, 'waiting']);
            Route::post('remote-verify/requests/{remoteRequest}/complete', [RemoteVerifyController::class, 'complete']);
            Route::post('remote-verify/pair', [RemoteVerifyController::class, 'pair'])
                ->middleware('throttle:10,1');
            Route::post('remote-verify/requests', [RemoteVerifyController::class, 'store']);
            Route::get('remote-verify/requests/{remoteRequest}', [RemoteVerifyController::class, 'show']);
            Route::post('remote-verify/requests/{remoteRequest}/cancel', [RemoteVerifyController::class, 'cancel']);
        });
        Route::get('redemptions/export', [RedemptionController::class, 'export'])
            ->middleware('permission:redemptions.export');
        Route::middleware('permission:redemptions.view')->group(function () {
            Route::get('redemptions', [RedemptionController::class, 'index']);
            Route::get('redemptions/{redemption}', [RedemptionController::class, 'show']);
        });

        // ── Notifications (SMS log) ────────────────────────────────────
        // Export sits before the parameterised routes so the `export` segment
        // isn't swallowed as a model binding.
        Route::get('sms-logs/export', [SmsLogController::class, 'export'])
            ->middleware('permission:notifications.export');
        Route::middleware('permission:notifications.view')->group(function () {
            Route::get('sms-logs', [SmsLogController::class, 'index']);
            Route::get('sms-logs/stats', [SmsLogController::class, 'stats']);
            Route::get('sms-logs/pin-display', [SmsLogController::class, 'pinDisplay']);
            Route::get('sms-logs/{smsLog}', [SmsLogController::class, 'show']);
        });
        Route::put('sms-logs/pin-display', [SmsLogController::class, 'setPinDisplay'])
            ->middleware('permission:notifications.show_pins');
        Route::post('sms-logs/{smsLog}/resend', [SmsLogController::class, 'resend'])
            ->middleware('permission:notifications.resend');

        // ── Beneficiary roster (PMU's official list) ───────────────────
        // `suggest` is what the registration app calls after scanning an ID
        // card: it ranks the lines that might be this person and says why.
        // It only ever ranks. Binding is a separate, permissioned act, and
        // `roster.import` is separate again — loading PMU's list is an HQ
        // decision, not something an enumerator does from a handset.
        Route::middleware('permission:roster.view')->group(function () {
            Route::get('roster', [RosterController::class, 'index']);
            Route::get('roster/progress', [RosterController::class, 'progress']);
            Route::get('roster/export', [RosterController::class, 'export'])
                ->middleware('permission:roster.export');
            // The matching queue. Before roster/{rosterEntry} so it is not taken for an id.
            Route::get('roster/reconcile', [RosterReconcileController::class, 'index']);
            Route::get('roster/reconcile/{farmer}', [RosterReconcileController::class, 'show']);
            Route::post('roster/suggest', [RosterController::class, 'suggest']);
            Route::get('roster/{rosterEntry}', [RosterController::class, 'show']);

            // Field verification: is the scanned card on the list, and the
            // FOs the handset keeps offline. See VerificationController.
            Route::get('verification/fos', [VerificationController::class, 'fos']);
            Route::post('verification/lookup', [VerificationController::class, 'lookup']);
        });
        Route::middleware('permission:roster.match')->group(function () {
            Route::post('roster/bind', [RosterController::class, 'bind']);
            Route::post('roster/reconcile/{farmer}/confirm', [RosterReconcileController::class, 'confirm']);
            Route::post('roster/reconcile/{farmer}/not-on-list', [RosterReconcileController::class, 'notOnList']);
            Route::post('roster/reconcile/{farmer}/reopen', [RosterReconcileController::class, 'reopen']);
            Route::post('roster/{rosterEntry}/unbind', [RosterController::class, 'unbind']);
            Route::post('roster/{rosterEntry}/discard', [RosterController::class, 'discard']);
        });

        // ── Imports ────────────────────────────────────────────────────
        // A dry run and a commit are the same request with a different mode,
        // so an operator can always look before writing.
        Route::middleware('permission:roster.import')->group(function () {
            Route::get('imports', [ImportBatchController::class, 'index']);
            Route::get('imports/types', [ImportBatchController::class, 'types']);
            Route::post('imports', [ImportBatchController::class, 'store']);
            Route::get('imports/{import}', [ImportBatchController::class, 'show']);
            Route::get('imports/{import}/errors', [ImportBatchController::class, 'errors']);
            Route::get('imports/{import}/errors/export', [ImportBatchController::class, 'exportErrors']);
            Route::post('imports/{import}/cancel', [ImportBatchController::class, 'cancel']);
        });

        // ── Message templates (the SMS builder) ────────────────────────
        // Triggers and their variables are fixed in code; only the wording is
        // editable, and editing it is its own permission — a bad template
        // reaches every beneficiary at once.
        Route::middleware('permission:notifications.view')->group(function () {
            Route::get('message-templates', [MessageTemplateController::class, 'index']);
            Route::get('message-templates/catalog', [MessageTemplateController::class, 'catalog']);
            Route::get('message-templates/{messageTemplate}', [MessageTemplateController::class, 'show']);
        });
        Route::middleware('permission:notifications.templates')->group(function () {
            Route::post('message-templates', [MessageTemplateController::class, 'store']);
            Route::post('message-templates/preview', [MessageTemplateController::class, 'preview']);
            Route::post('message-templates/sync', [MessageTemplateController::class, 'sync']);
            Route::put('message-templates/{messageTemplate}', [MessageTemplateController::class, 'update']);
            Route::patch('message-templates/{messageTemplate}', [MessageTemplateController::class, 'update']);
            Route::post('message-templates/{messageTemplate}/reset', [MessageTemplateController::class, 'reset']);
        });

        // ── Outbox ─────────────────────────────────────────────────────
        // Literal segments (`export`, `stats`, `retry-failed`) are registered
        // before the parameterised routes so they are not swallowed as model
        // bindings.
        Route::get('outbox/export', [OutboxController::class, 'export'])
            ->middleware('permission:notifications.export');
        Route::post('outbox/retry-failed', [OutboxController::class, 'retryFailed'])
            ->middleware('permission:notifications.resend');
        Route::middleware('permission:notifications.view')->group(function () {
            Route::get('outbox', [OutboxController::class, 'index']);
            Route::get('outbox/stats', [OutboxController::class, 'stats']);
            Route::get('outbox/{outboxMessage}', [OutboxController::class, 'show']);
        });
        Route::middleware('permission:notifications.resend')->group(function () {
            Route::post('outbox/{outboxMessage}/retry', [OutboxController::class, 'retry']);
            Route::post('outbox/{outboxMessage}/resend', [OutboxController::class, 'resend']);
        });
        Route::post('outbox/{outboxMessage}/cancel', [OutboxController::class, 'cancel'])
            ->middleware('permission:notifications.cancel');

        // ── Users ──────────────────────────────────────────────────────
        // Before users/{user}, or "office-options" would be read as a user id.
        Route::get('users/office-options', [UserController::class, 'officeOptions'])
            ->middleware('permission:users.update');
        Route::middleware('permission:users.view')->group(function () {
            Route::get('users', [UserController::class, 'index']);
            Route::get('users/{user}', [UserController::class, 'show']);
        });
        // Releasing a device is separate from `users.update`: it is the
        // recovery path for a lost handset and an officer needs it in the
        // field, but it should not imply the right to edit accounts.
        Route::post('users/{user}/release-device', [UserController::class, 'releaseDevice'])
            ->middleware('permission:users.release_device');
        Route::middleware('permission:users.update')->group(function () {
            Route::post('users', [UserController::class, 'store']);
            Route::put('users/{user}', [UserController::class, 'update']);
            Route::patch('users/{user}', [UserController::class, 'update']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
        });

        // ── Roles & Permissions ────────────────────────────────────────
        Route::middleware('permission:roles.view')->group(function () {
            Route::get('roles', [RoleController::class, 'index']);
            Route::get('permissions/matrix', [PermissionMatrixController::class, 'index']);
        });
        Route::middleware('permission:roles.update')->group(function () {
            Route::post('roles', [RoleController::class, 'store']);
            Route::patch('roles/{role}', [RoleController::class, 'update']);
            Route::delete('roles/{role}', [RoleController::class, 'destroy']);
            Route::post('roles/{role}/permissions/set-level', [RoleController::class, 'setLevel']);
            Route::post('roles/{role}/permissions/toggle', [RoleController::class, 'togglePermission']);
            Route::post('permissions/sync', [PermissionMatrixController::class, 'sync']);
        });

        // ── Dashboards (read-only stats) ───────────────────────────────
        Route::middleware('permission:dashboards.view')->group(function () {
            Route::get('stats', [StatsController::class, 'index']);
            Route::get('stats/breakdowns', [StatsController::class, 'breakdowns']);
            Route::get('stats/verification', [StatsController::class, 'verification']);
        });

        // ── Reports ────────────────────────────────────────────────────
        Route::middleware('permission:reports.view')->group(function () {
            Route::get('reports/district-reach', [ReportsController::class, 'districtReach']);
            Route::get('reports/voucher-funnel', [ReportsController::class, 'voucherFunnel']);
            Route::get('reports/dealer-scorecard', [ReportsController::class, 'dealerScorecard']);
            Route::get('reports/validation-pipeline', [ReportsController::class, 'validationPipeline']);

            Route::get('reports/district-reach/pdf', [ReportsController::class, 'exportDistrictReachPdf']);
            Route::get('reports/voucher-funnel/pdf', [ReportsController::class, 'exportVoucherFunnelPdf']);
            Route::get('reports/dealer-scorecard/pdf', [ReportsController::class, 'exportDealerScorecardPdf']);
            Route::get('reports/validation-pipeline/pdf', [ReportsController::class, 'exportValidationPipelinePdf']);
        });

        // ── Audit log ──────────────────────────────────────────────────
        // Export sits before the parameterised routes so the `export` segment
        // isn't swallowed as a model-binding (no model binding here, but the
        // ordering keeps the resource pattern consistent).
        Route::get('audit-events/export', [AuditController::class, 'export'])
            ->middleware('permission:audit.export');
        Route::middleware('permission:audit.view')->group(function () {
            Route::get('audit-events', [AuditController::class, 'index']);
            Route::get('audit-events/stats', [AuditController::class, 'stats']);
            Route::get('audit-events/subject/{type}/{id}', [AuditController::class, 'forSubject']);
        });
    });
});
