<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplikasi HP: atasan yang belum memasang 2FA hanya boleh membuka Profil, menu 2FA, dan keluar.
 */
class EnsureAppMfaIsSetUp
{
    private const ALLOWED_ROUTES = [
        'api.v1.auth.logout',
        'api.v1.me.show',
        'api.v1.me.photo.show',
        'api.v1.me.device-token',
        'api.v1.me.security',
        'api.v1.me.2fa.setup',
        'api.v1.me.2fa.confirm',
        'api.v1.branding',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->hasTwoFactorEnabled() && $user->requiresAppMfa()
            && ! in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return response()->json([
                'message' => 'Akun atasan wajib memasang 2FA dulu.',
                'reason' => 'mfa_setup_required',
            ], 403);
        }

        return $next($request);
    }
}
