<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tolak akses ke tenant yang dinonaktifkan pemilik SaaS atau masa sewanya habis.
 */
class EnsureTenantIsAccessible
{
    public const MESSAGE = 'Layanan untuk perusahaan ini sedang tidak aktif. Hubungi penyedia layanan.';

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if ($tenant instanceof Tenant && ! $tenant->isAccessible()) {
            abort(403, self::MESSAGE);
        }

        return $next($request);
    }
}
