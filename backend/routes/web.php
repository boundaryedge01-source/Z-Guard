<?php

use App\Http\Controllers\TlsDomainCheckController;
use Illuminate\Support\Facades\Route;

// Pemeriksaan domain untuk sertifikat HTTPS otomatis (Caddy on-demand TLS), lihat docker/Caddyfile.
Route::get('/_tls/allowed', TlsDomainCheckController::class)->name('tls.allowed');

/*
| Route domain pusat (pemilik SaaS). Dibatasi per domain pusat agar tidak bentrok dengan route tenant.
*/
foreach (config('tenancy.central_domains') as $centralDomain) {
    Route::domain($centralDomain)->group(function (): void {
        Route::redirect('/', '/owner');
    });
}
