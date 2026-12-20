<?php

use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LocalesController;
use App\Http\Controllers\Api\V1\LogoutController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\MasterDataCsvController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeMenusController;
use App\Http\Controllers\Api\V1\MeNotificationController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\MeSessionController;
use App\Http\Controllers\Api\V1\NotificationTemplateController;
use App\Http\Controllers\Api\V1\NumberSeriesController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SettingImageController;
use App\Http\Controllers\Api\V1\UnitConversionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserCsvController;
use App\Http\Controllers\Api\V1\UserSessionController;
use App\Http\Controllers\Api\V1\UserStatusController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Support\MasterData;
use Illuminate\Support\Facades\Route;

Route::bind('record', fn (string $value, Illuminate\Routing\Route $route) => MasterData::model((string) $route->parameter('list'))::query()->findOrFail($value));

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class);
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('meta/locales', LocalesController::class);
        Route::get('public/settings', [SettingController::class, 'publicShow']);
    });

    // Authenticated routes. Module routes add ->middleware('can:<permission>').
    Route::middleware(['auth:api', EnsureUserIsActive::class, 'throttle:api'])->group(function (): void {
        Route::get('me', MeController::class);
        Route::get('me/menus', MeMenusController::class);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::get('me/sessions', [MeSessionController::class, 'index']);
        Route::delete('me/sessions/{session}', [MeSessionController::class, 'destroy']);
        Route::get('me/notifications', [MeNotificationController::class, 'index']);
        Route::post('me/notifications/read-all', [MeNotificationController::class, 'readAll']);
        Route::post('me/notifications/{notification}/read', [MeNotificationController::class, 'read']);
        Route::post('logout', LogoutController::class);
        Route::get('dashboard', DashboardController::class)->middleware('can:dashboard.view');

        Route::post('settings/logo', [SettingImageController::class, 'storeLogo']);
        Route::delete('settings/logo', [SettingImageController::class, 'destroyLogo']);
        Route::post('settings/favicon', [SettingImageController::class, 'storeFavicon']);
        Route::delete('settings/favicon', [SettingImageController::class, 'destroyFavicon']);
        Route::apiSingleton('settings', SettingController::class);

        // Access: users, roles (+ the permission list for the matrix), menu tree
        Route::patch('users/{user}/status', UserStatusController::class);
        Route::get('users/{user}/sessions', [UserSessionController::class, 'index']);
        Route::delete('users/{user}/sessions', [UserSessionController::class, 'destroy']);
        Route::get('users/export', [UserCsvController::class, 'export']);
        Route::post('users/import', [UserCsvController::class, 'import']);
        Route::apiResource('users', UserController::class);
        Route::apiResource('roles', RoleController::class);
        Route::get('permissions', PermissionController::class)->middleware('can:roles.view');
        Route::put('menus/reorder', [MenuController::class, 'reorder']);
        Route::get('menus', [MenuController::class, 'index']);
        Route::patch('menus/{menu}', [MenuController::class, 'update']);
        Route::post('menus', [MenuController::class, 'store']);
        Route::delete('menus/{menu}', [MenuController::class, 'destroy']);
        Route::apiResource('audit-logs', AuditLogController::class)->only(['index', 'show'])->parameters(['audit-logs' => 'auditLog'])->middleware('can:audit.view');

        // Platform services: files on records, notification wording
        Route::get('attachments/{type}/{id}', [AttachmentController::class, 'index'])->whereNumber('id');
        Route::post('attachments/{type}/{id}', [AttachmentController::class, 'store'])->whereNumber('id');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'show']);
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy']);
        Route::get('notification-templates', [NotificationTemplateController::class, 'index']);
        Route::patch('notification-templates/{notificationTemplate}', [NotificationTemplateController::class, 'update']);

        Route::apiResource('number-series', NumberSeriesController::class)->only(['index', 'show', 'update'])->parameters(['number-series' => 'numberSeries']);
        Route::post('units/convert', UnitConversionController::class)->middleware('can:master_data.view');

        // Master data lists, one controller for all of them (config/master_data.php)
        Route::prefix('master/{list}')->where(['list' => implode('|', array_keys(config('master_data.lists'))), 'record' => '[0-9]+'])->group(function (): void {
            Route::get('export', [MasterDataCsvController::class, 'export']);
            Route::post('import', [MasterDataCsvController::class, 'import']);
            Route::get('/', [MasterDataController::class, 'index']);
            Route::post('/', [MasterDataController::class, 'store']);
            Route::get('{record}', [MasterDataController::class, 'show']);
            Route::patch('{record}', [MasterDataController::class, 'update']);
            Route::delete('{record}', [MasterDataController::class, 'destroy']);
        });

        // <make:module routes> new modules register their routes above this line
    });
});
