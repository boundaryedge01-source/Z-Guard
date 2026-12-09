<?php

declare(strict_types=1);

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
});
