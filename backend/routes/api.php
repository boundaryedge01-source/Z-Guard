<?php

use App\Enums\RequestType;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AssetController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PatrolController;
use App\Http\Controllers\Api\V1\PayslipController;
use App\Http\Controllers\Api\V1\PostReportController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\Requests\AttendanceCorrectionController;
use App\Http\Controllers\Api\V1\Requests\ExpenditureController;
use App\Http\Controllers\Api\V1\Requests\LeaveRequestController;
use App\Http\Controllers\Api\V1\Requests\LoanController;
use App\Http\Controllers\Api\V1\Requests\OvertimeRequestController;
use App\Http\Controllers\Api\V1\Requests\ResignationController;
use App\Http\Controllers\Api\V1\Requests\SupplyRequestController;
use App\Http\Controllers\Api\V1\SecurityController;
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

    Route::middleware('throttle:login')->group(function (): void {
        Route::post('auth/google/exchange', [AuthController::class, 'googleExchange'])->name('auth.google.exchange');
        Route::post('auth/2fa', [AuthController::class, 'twoFactor'])->name('auth.2fa');
    });

    Route::middleware(['auth:sanctum', 'employee', 'app.mfa', 'throttle:api'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('me/security', [SecurityController::class, 'show'])->name('me.security');
        Route::middleware('throttle:login')->group(function (): void {
            Route::post('me/2fa/setup', [SecurityController::class, 'startTwoFactor'])->name('me.2fa.setup');
            Route::post('me/2fa/confirm', [SecurityController::class, 'confirmTwoFactor'])->name('me.2fa.confirm');
            Route::post('me/2fa/disable', [SecurityController::class, 'disableTwoFactor'])->name('me.2fa.disable');
            Route::post('me/google/link', [SecurityController::class, 'linkGoogle'])->name('me.google.link');
            Route::post('me/google/link/confirm', [SecurityController::class, 'confirmGoogleLink'])->name('me.google.link.confirm');
        });
        Route::delete('me/google', [SecurityController::class, 'unlinkGoogle'])->name('me.google.unlink');

        Route::get('me', [ProfileController::class, 'show'])->name('me.show');
        Route::get('me/photo', [ProfileController::class, 'photo'])->name('me.photo.show');
        Route::post('me/photo', [ProfileController::class, 'updatePhoto'])->middleware('throttle:uploads')->name('me.photo.update');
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
        Route::put('me/device-token', [NotificationController::class, 'deviceToken'])->name('me.device-token');

        Route::get('patrol/today', [PatrolController::class, 'today'])->name('patrol.today');
        Route::get('patrol/team', [PatrolController::class, 'team'])->name('patrol.team');
        Route::post('patrol/check', [PatrolController::class, 'check'])->middleware('throttle:60,1')->name('patrol.check');
        Route::post('patrol/scan', [PatrolController::class, 'scan'])->middleware('throttle:attendance')->name('patrol.scan');
        Route::get('patrol/rounds/{id}', [PatrolController::class, 'round'])->whereNumber('id')->name('patrol.rounds.show');
        Route::get('patrol/scans/{id}/photo', [PatrolController::class, 'photo'])->whereNumber('id')->name('patrol.scans.photo');

        Route::get('reports', [PostReportController::class, 'index'])->name('reports.index');
        Route::post('reports', [PostReportController::class, 'store'])->middleware('throttle:requests')->name('reports.store');
        Route::get('reports/{id}', [PostReportController::class, 'show'])->whereNumber('id')->name('reports.show');
        Route::post('reports/{id}/replies', [PostReportController::class, 'reply'])->whereNumber('id')->middleware('throttle:requests')->name('reports.reply');
        Route::post('reports/{id}/close', [PostReportController::class, 'close'])->whereNumber('id')->name('reports.close');
        Route::get('reports/{id}/photo', [PostReportController::class, 'photo'])->whereNumber('id')->name('reports.photo');
        Route::get('reports/{id}/replies/{replyId}/photo', [PostReportController::class, 'replyPhoto'])
            ->whereNumber(['id', 'replyId'])->name('reports.replies.photo');

        Route::post('supply-requests/{id}/shipped', [SupplyRequestController::class, 'shipped'])->whereNumber('id')->name('supply-requests.shipped');
        Route::post('supply-requests/{id}/received', [SupplyRequestController::class, 'received'])->whereNumber('id')->name('supply-requests.received');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        Route::get('leave-types', [LeaveController::class, 'types'])->name('leave-types.index');
        Route::get('leave-balance', [LeaveController::class, 'balance'])->name('leave-balance');

        // Pengajuan milik pegawai. Ubah dengan file: kirim POST + _method=PUT (multipart).
        // Nilai ketiga: modul opsional yang harus aktif (null = selalu aktif).
        $requestControllers = [
            'leave-requests' => [LeaveRequestController::class, null],
            'overtime-requests' => [OvertimeRequestController::class, null],
            'resignations' => [ResignationController::class, 'resignation'],
            'attendance-corrections' => [AttendanceCorrectionController::class, null],
            'loan-requests' => [LoanController::class, 'payroll'],
            'expenditure-requests' => [ExpenditureController::class, 'assets'],
            'supply-requests' => [SupplyRequestController::class, null],
        ];
        foreach ($requestControllers as $uri => [$controller, $module]) {
            Route::middleware($module ? ["module:{$module}"] : [])->group(function () use ($uri, $controller): void {
                Route::get($uri, [$controller, 'index'])->name("{$uri}.index");
                Route::post($uri, [$controller, 'store'])->middleware('throttle:requests')->name("{$uri}.store");
                Route::get("{$uri}/{id}", [$controller, 'show'])->whereNumber('id')->name("{$uri}.show");
                Route::put("{$uri}/{id}", [$controller, 'update'])->whereNumber('id')->middleware('throttle:requests')->name("{$uri}.update");
                Route::post("{$uri}/{id}/cancel", [$controller, 'cancel'])->whereNumber('id')->name("{$uri}.cancel");
            });
        }

        Route::middleware('module:payroll')->group(function (): void {
            Route::get('loans/summary', [LoanController::class, 'summary'])->name('loans.summary');
            Route::get('payslips', [PayslipController::class, 'index'])->name('payslips.index');
            Route::get('payslips/{id}', [PayslipController::class, 'show'])->whereNumber('id')->name('payslips.show');
            Route::get('payslips/{id}/pdf', [PayslipController::class, 'pdf'])
                ->whereNumber('id')->middleware('throttle:downloads')->name('payslips.pdf');
        });

        Route::middleware('module:assets')->group(function (): void {
            Route::get('expenditure-categories', [ExpenditureController::class, 'categories'])->name('expenditure-categories.index');
            Route::get('assets/mine', [AssetController::class, 'mine'])->name('assets.mine');
            Route::post('assets/assignments/{id}/confirm', [AssetController::class, 'confirm'])
                ->whereNumber('id')->middleware('throttle:requests')->name('assets.confirm');
        });

        $requestTypes = RequestType::employeeRequestValues();
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::get('approvals/history', [ApprovalController::class, 'history'])->name('approvals.history');
        Route::get('approvals/{type}/{id}', [ApprovalController::class, 'show'])
            ->whereIn('type', $requestTypes)->whereNumber('id')->name('approvals.show');
        Route::post('approvals/{type}/{id}/approve', [ApprovalController::class, 'approve'])
            ->whereIn('type', $requestTypes)->whereNumber('id')->middleware('throttle:requests')->name('approvals.approve');
        Route::post('approvals/{type}/{id}/reject', [ApprovalController::class, 'reject'])
            ->whereIn('type', $requestTypes)->whereNumber('id')->middleware('throttle:requests')->name('approvals.reject');
        Route::get('requests/{type}/{id}/attachment', [ApprovalController::class, 'attachment'])
            ->whereIn('type', $requestTypes)->whereNumber('id')->name('requests.attachment');

        Route::get('attendances/{attendance}/photo/{type}', [AttendanceController::class, 'photo'])
            ->whereIn('type', ['in', 'out'])
            ->name('attendances.photo');
    });
});
