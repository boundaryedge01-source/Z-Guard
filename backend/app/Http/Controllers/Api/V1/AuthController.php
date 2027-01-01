<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLogger;
use App\Domain\Auth\AppLogin;
use App\Domain\Auth\GoogleAccounts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login pegawai dengan NIP dan password, balas token Sanctum.
     */
    public function login(LoginRequest $request, AuditLogger $audit, AppLogin $login): JsonResponse
    {
        $user = User::query()->with('employee')->where('nip', $request->string('nip'))->first();

        $password = (string) $request->string('password');

        $valid = Hash::check($password, $user?->password ?? self::dummyHash());
        if ($user === null || ! $valid) {
            // Hash tetap dihitung walau NIP tidak ada, agar waktu respons tidak membocorkan NIP yang terdaftar.
            $audit->record('api.login_failed', context: [
                'identifier_hash' => $audit->identifierHash('login', (string) $request->string('nip')),
                'known_account' => $user !== null,
            ], actor: $user);

            throw ValidationException::withMessages(['nip' => 'NIP atau password salah.']);
        }

        if (Hash::needsRehash($user->password)) {
            // Hash lama (bcrypt) diganti Argon2id saat login berhasil.
            $user->forceFill(['password' => $password]);
        }

        if (! $user->is_active || $user->employee === null || ! $user->employee->is_active) {
            throw ValidationException::withMessages(['nip' => 'Akun Anda tidak aktif. Hubungi admin.']);
        }

        if ($user->isDirty('password')) {
            $user->save();
        }

        return response()->json($login->complete($user, (string) $request->input('device_name', 'mobile'), 'password'));
    }

    /**
     * Tukar kode sekali pakai dari tautan balik Google (PKCE: hanya aplikasi yang memulai yang tahu verifier-nya).
     */
    public function googleExchange(Request $request, GoogleAccounts $accounts, AppLogin $login): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $accounts->redeemAppCode($data['code'], $data['code_verifier']);
        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'Login Google sudah kedaluwarsa. Coba lagi.']);
        }
        if (! AppLogin::canUseApp($user)) {
            throw ValidationException::withMessages(['code' => 'Akun Anda tidak aktif. Hubungi admin.']);
        }

        return response()->json($login->complete($user, $data['device_name'] ?? 'mobile', 'google'));
    }

    /**
     * Langkah kedua: kode Google Authenticator atau kode pemulihan.
     */
    public function twoFactor(Request $request, AppLogin $login): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:40'],
        ], ['code.required' => 'Kode wajib diisi.']);

        return response()->json($login->verifyChallenge($data['challenge'], $data['code']));
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('zguard-dummy-password');
    }

    public function logout(Request $request, AuditLogger $audit): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        $audit->record('api.logout', actor: $request->user());

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
