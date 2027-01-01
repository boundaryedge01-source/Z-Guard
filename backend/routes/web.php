<?php

use App\Http\Controllers\DailyCronController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\TlsDomainCheckController;
use Illuminate\Support\Facades\Route;

// Pemeriksaan domain untuk sertifikat HTTPS otomatis (Caddy on-demand TLS), lihat docker/Caddyfile.
Route::get('/_tls/allowed', TlsDomainCheckController::class)->name('tls.allowed');

// Tugas harian di Vercel (pengganti schedule:work), dipanggil Vercel Cron dengan CRON_SECRET.
Route::get('/_cron/harian', DailyCronController::class)->name('cron.daily');

// Kebijakan privasi: publik, sama di domain pusat dan semua domain perusahaan.
Route::view('/kebijakan-privasi', 'legal.privacy')->name('privacy');

/*
| Route domain pusat (pemilik SaaS). Dibatasi per domain pusat agar tidak bentrok dengan route tenant.
*/
foreach (config('tenancy.central_domains') as $centralDomain) {
    Route::domain($centralDomain)->group(function (): void {
        Route::redirect('/', '/owner');

        // "Lanjutkan dengan Google" untuk panel pemilik.
        Route::middleware('throttle:30,1')->prefix('auth/google')->group(function (): void {
            Route::get('redirect', [GoogleAuthController::class, 'redirect']);
            Route::get('link', [GoogleAuthController::class, 'link'])->middleware('auth:owner');
            Route::get('callback', [GoogleAuthController::class, 'callback']);
        });
    });
}
