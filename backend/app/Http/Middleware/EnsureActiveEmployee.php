<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveEmployee
{
    /**
     * Hanya akun pegawai yang aktif yang boleh memakai API mobile.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_active || $user->employee === null || ! $user->employee->is_active) {
            return response()->json(['message' => 'Akun Anda tidak aktif. Hubungi admin.'], 403);
        }

        return $next($request);
    }
}
