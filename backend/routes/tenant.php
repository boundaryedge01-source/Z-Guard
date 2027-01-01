<?php

declare(strict_types=1);

use App\Enums\RequestType;
use App\Http\Controllers\AssetLabelController;
use App\Http\Controllers\PatrolQrController;
use App\Http\Controllers\PayslipDocumentController;
use App\Http\Controllers\RequestDocumentController;
use App\Http\Controllers\SecureFileController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Route web tenant
|--------------------------------------------------------------------------
|
| Berlaku di subdomain/domain perusahaan penyewa. Panel admin (/admin) didaftarkan oleh
| AdminPanelProvider dan API oleh routes/api.php, keduanya dengan middleware tenancy yang sama.
|
*/

Route::middleware([
    'web',
    InitializeTenancyByDomainOrSubdomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function (): void {
    Route::redirect('/', '/admin')->name('tenant.home');

    // File privat terenkripsi (selfie, foto pegawai, lampiran) untuk tampilan web admin: tautan bertanda tangan.
    Route::get('admin/files/{path}', SecureFileController::class)
        ->middleware(['tenant.accessible', 'auth', 'signed'])
        ->where('path', '.*')
        ->name('secure-files.show');

    Route::get('admin/payslips/{payslip}/pdf', PayslipDocumentController::class)
        ->middleware(['tenant.accessible', 'auth', 'module:payroll', 'throttle:downloads'])
        ->whereNumber('payslip')
        ->name('payslips.pdf');

    Route::get('admin/patrol-qr', PatrolQrController::class)
        ->middleware(['tenant.accessible', 'auth', 'throttle:downloads'])
        ->name('patrol.qr');

    Route::get('admin/asset-labels', AssetLabelController::class)
        ->middleware(['tenant.accessible', 'auth', 'module:assets', 'throttle:downloads'])
        ->name('assets.labels');

    // Lampiran dan formulir cetak pengajuan untuk web admin.
    Route::middleware(['tenant.accessible', 'auth'])->prefix('admin/requests/{type}/{id}')->group(function (): void {
        $types = RequestType::employeeRequestValues();

        Route::get('attachment', [RequestDocumentController::class, 'attachment'])
            ->whereIn('type', $types)->whereNumber('id')->name('requests.attachment');
        Route::get('print', [RequestDocumentController::class, 'print'])
            ->whereIn('type', $types)->whereNumber('id')->name('requests.print');
    });
});
