<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\EmployeeProfileResource;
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
    public function login(LoginRequest $request, AuditLogger $audit): JsonResponse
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

        $user->forceFill(['last_login_at' => now()])->save();
        $audit->record('api.login', context: ['device' => $request->input('device_name', 'mobile')], actor: $user);
        $token = $user->createToken($request->input('device_name', 'mobile'))->plainTextToken;

        return response()->json([
            'token' => $token,
            'employee' => new EmployeeProfileResource($user->employee->load(['position', 'department', 'branch', 'area', 'supervisor'])),
        ]);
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
