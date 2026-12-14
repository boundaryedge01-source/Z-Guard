<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Illuminate\Http\Request;

/**
 * 2FA (TOTP) wajib untuk semua akun panel web.
 *
 * Dicek setiap permintaan (bukan saat rute didaftarkan) supaya REQUIRE_MFA bisa
 * diubah di .env tanpa membersihkan cache rute, dan supaya bisa diuji.
 */
class RequirePanelMultiFactorAuthentication extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! config('zguard.security.require_mfa')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
