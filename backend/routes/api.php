<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ShiftController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
| API aplikasi pegawai. Selalu berjalan dalam konteks tenant (subdomain/domain perusahaan),
| sehingga setiap perusahaan memakai database-nya sendiri.
*/

Route::prefix('v1')->name('api.v1.')->middleware([
    InitializeTenancyByDomainOrSubdomain::class,
    PreventAccessFromCentralDomains::class,
    'tenant.accessible',
])->group(function (): void {
    Route::get('branding', BrandingController::class)->name('branding');

    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'employee'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('me', [ProfileController::class, 'show'])->name('me.show');
        Route::get('me/photo', [ProfileController::class, 'photo'])->name('me.photo.show');
        Route::post('me/photo', [ProfileController::class, 'updatePhoto'])->name('me.photo.update');
        Route::put('me/password', [ProfileController::class, 'updatePassword'])->name('me.password');

        Route::get('home', HomeController::class)->name('home');
        Route::get('shifts/today', [ShiftController::class, 'today'])->name('shifts.today');

        Route::get('attendances', [AttendanceController::class, 'index'])->name('attendances.index');
        Route::post('attendances/check-in', [AttendanceController::class, 'checkIn'])
            ->middleware('throttle:attendance')
            ->name('attendances.check-in');
        Route::post('attendances/check-out', [AttendanceController::class, 'checkOut'])
            ->middleware('throttle:attendance')
            ->name('attendances.check-out');
        Route::get('attendances/{attendance}/photo/{type}', [AttendanceController::class, 'photo'])
            ->whereIn('type', ['in', 'out'])
            ->name('attendances.photo');
    });
});
