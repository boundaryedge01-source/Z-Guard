<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel pemilik SaaS hanya bisa dibuka dari domain pusat, tidak dari subdomain tenant.
 */
class EnsureCentralDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->getHost(), config('tenancy.central_domains'), true), 404);

        return $next($request);
    }
}
