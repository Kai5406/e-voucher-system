<?php

use App\Http\Controllers\Api\V1\AgroDealerController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DistrictController;
use App\Http\Controllers\Api\V1\FarmerController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\LocationLookupController;
use App\Http\Controllers\Api\V1\PackageController;
use App\Http\Controllers\Api\V1\PermissionMatrixController;
use App\Http\Controllers\Api\V1\RedemptionController;
use App\Http\Controllers\Api\V1\ReportsController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SeasonController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VoucherController;
use Illuminate\Support\Facades\Route;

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
    Route::post('auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::patch('auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('auth/change-password', [AuthController::class, 'changePassword']);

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
        });

        // ── Groups ──────────────────────────────────────────────────────
        // Export route MUST be registered before `groups/{group}` so the
        // literal `export` segment isn't swallowed as a model-binding.
        Route::get('groups/export', [GroupController::class, 'export'])
            ->middleware('permission:groups.view');
        Route::middleware('permission:groups.view')->group(function () {
            Route::get('groups', [GroupController::class, 'index']);
            Route::get('groups/{group}', [GroupController::class, 'show']);
        });
        Route::middleware('permission:groups.update')->group(function () {
            Route::post('groups', [GroupController::class, 'store']);
            Route::put('groups/{group}', [GroupController::class, 'update']);
            Route::patch('groups/{group}', [GroupController::class, 'update']);
            Route::delete('groups/{group}', [GroupController::class, 'destroy']);
        });
        Route::post('groups/{group}/validate', [GroupController::class, 'validateGroup'])
            ->middleware('permission:groups.validate');

        // ── Farmers ─────────────────────────────────────────────────────
        Route::get('farmers/export', [FarmerController::class, 'export'])
            ->middleware('permission:farmers.view');
        Route::middleware('permission:farmers.view')->group(function () {
            Route::get('farmers', [FarmerController::class, 'index']);
            Route::get('farmers/{farmer}', [FarmerController::class, 'show']);
        });
        Route::middleware('permission:farmers.update')->group(function () {
            Route::post('farmers', [FarmerController::class, 'store']);
            Route::put('farmers/{farmer}', [FarmerController::class, 'update']);
            Route::patch('farmers/{farmer}', [FarmerController::class, 'update']);
            Route::delete('farmers/{farmer}', [FarmerController::class, 'destroy']);
        });
        // Bulk routes MUST come before the parameterised single-farmer route
        // — otherwise `bulk` is resolved as a {farmer} model binding and 404s.
        Route::post('farmers/bulk/validation', [FarmerController::class, 'bulkValidate'])
            ->middleware('permission:farmers.validate');
        Route::post('farmers/bulk/delete', [FarmerController::class, 'bulkDelete'])
            ->middleware('permission:farmers.update');
        Route::post('farmers/{farmer}/validation', [FarmerController::class, 'changeValidation'])
            ->middleware('permission:farmers.validate');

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
        Route::get('vouchers/lookup', [VoucherController::class, 'lookup'])
            ->middleware('permission:vouchers.view');
        Route::get('vouchers/export', [VoucherController::class, 'export'])
            ->middleware('permission:vouchers.view');
        Route::get('dealer/dashboard', [VoucherController::class, 'dealerDashboard'])
            ->middleware('permission:redemptions.create');
        Route::middleware('permission:vouchers.view')->group(function () {
            Route::get('vouchers', [VoucherController::class, 'index']);
            Route::get('vouchers/{voucher}', [VoucherController::class, 'show']);
        });
        Route::post('vouchers', [VoucherController::class, 'store'])
            ->middleware('permission:vouchers.allocate');
        Route::post('vouchers/{voucher}/cancel', [VoucherController::class, 'cancel'])
            ->middleware('permission:vouchers.cancel');
        Route::delete('vouchers/{voucher}', [VoucherController::class, 'destroy'])
            ->middleware('permission:vouchers.delete');

        // ── Agro-dealers ────────────────────────────────────────────────
        Route::get('agro-dealers/export', [AgroDealerController::class, 'export'])
            ->middleware('permission:dealers.view');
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

        // ── Redemptions ────────────────────────────────────────────────
        Route::post('redemptions', [RedemptionController::class, 'store'])
            ->middleware('permission:redemptions.create');
        Route::get('redemptions/export', [RedemptionController::class, 'export'])
            ->middleware('permission:redemptions.view');
        Route::middleware('permission:redemptions.view')->group(function () {
            Route::get('redemptions', [RedemptionController::class, 'index']);
            Route::get('redemptions/{redemption}', [RedemptionController::class, 'show']);
        });

        // ── Users ──────────────────────────────────────────────────────
        Route::middleware('permission:users.view')->group(function () {
            Route::get('users', [UserController::class, 'index']);
            Route::get('users/{user}', [UserController::class, 'show']);
        });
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
        Route::middleware('permission:audit.view')->group(function () {
            Route::get('audit-events', [AuditController::class, 'index']);
            Route::get('audit-events/subject/{type}/{id}', [AuditController::class, 'forSubject']);
        });
    });
});
