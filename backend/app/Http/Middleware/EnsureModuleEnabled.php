<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tutup rute modul opsional yang dimatikan untuk perusahaan ini (pemakaian: middleware('module:payroll')).
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! Module::from($module)->enabled()) {
            return response()->json(['message' => 'Fitur ini tidak aktif untuk perusahaan Anda.'], 403);
        }

        return $next($request);
    }
}
