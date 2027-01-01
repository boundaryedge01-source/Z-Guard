<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\GoogleOAuth;
use App\Domain\Auth\TwoFactorCodes;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menu Keamanan di Profil aplikasi: 2FA (Google Authenticator) dan sambungan akun Google.
 */
class SecurityController extends Controller
{
    public function __construct(private readonly TwoFactorCodes $codes) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($request->user()));
    }

    public function startTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            return response()->json(['message' => '2FA sudah aktif.'], 409);
        }

        return response()->json([...$this->codes->startSetup($user), 'issuer' => $this->codes->issuer()]);
    }

    public function confirmTwoFactor(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']], ['code.required' => 'Kode wajib diisi.']);
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            return response()->json(['message' => '2FA sudah aktif.'], 409);
        }

        $recoveryCodes = $this->codes->confirmSetup($user, $data['code']);
        if ($recoveryCodes === null) {
            throw ValidationException::withMessages(['code' => 'Kode tidak cocok. Pastikan jam HP otomatis, lalu ketik kode terbaru.']);
        }

        return response()->json([
            'recovery_codes' => $recoveryCodes,
            ...$this->state($user->refresh()),
        ]);
    }

    public function disableTwoFactor(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']], ['code.required' => 'Kode wajib diisi.']);
        $user = $request->user();
        if ($user->requiresAppMfa()) {
            return response()->json(['message' => '2FA wajib untuk akun atasan dan tidak bisa dimatikan.'], 403);
        }
        if (! $this->codes->verify($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Kode salah atau sudah dipakai.']);
        }

        $user->resetTwoFactor();

        return response()->json($this->state($user->refresh()));
    }

    /**
     * Tiket sekali pakai (5 menit) untuk membuka halaman sambung Google di browser tanpa membawa token login.
     */
    public function linkGoogle(Request $request): JsonResponse
    {
        if (! GoogleOAuth::isConfigured()) {
            return response()->json(['message' => 'Login Google belum diaktifkan oleh perusahaan.'], 409);
        }

        $ticket = Str::random(48);
        Cache::put('google-link-ticket:'.hash('sha256', $ticket), $request->user()->getKey(), now()->addMinutes(5));

        return response()->json(['ticket' => $ticket]);
    }

    /**
     * Simpan sambungan setelah tautan balik Google; kode terikat ke PKCE aplikasi dan ke akun yang sedang masuk.
     */
    public function confirmGoogleLink(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128'],
        ]);

        $pending = Cache::pull('google-link-code:'.hash('sha256', $data['code']));
        $expected = rtrim(strtr(base64_encode(hash('sha256', $data['code_verifier'], true)), '+/', '-_'), '=');
        $user = $request->user();
        if (! is_array($pending) || ! hash_equals($pending['challenge'], $expected) || $pending['user_id'] !== $user->getKey()) {
            throw ValidationException::withMessages(['code' => 'Waktu menyambungkan sudah habis. Coba lagi.']);
        }

        if (User::query()->where('google_sub', $pending['sub'])->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages(['code' => 'Akun Google ini sudah tersambung ke akun lain.']);
        }

        $user->linkGoogle($pending['sub'], $pending['email']);

        return response()->json($this->state($user->refresh()));
    }

    public function unlinkGoogle(Request $request): JsonResponse
    {
        $request->user()->unlinkGoogle();

        return response()->json($this->state($request->user()->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function state(User $user): array
    {
        return [
            'mfa_enabled' => $user->hasTwoFactorEnabled(),
            'mfa_required' => $user->requiresAppMfa(),
            'recovery_codes_left' => count($user->getAppAuthenticationRecoveryCodes() ?? []),
            'google_available' => GoogleOAuth::isConfigured(),
            'google_linked' => $user->hasGoogleLinked(),
            'google_email' => $user->google_email,
        ];
    }
}
