<?php

namespace App\Http\Controllers\Api\V1;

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
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->with('employee')->where('nip', $request->string('nip'))->first();

        if ($user === null || ! Hash::check($request->string('password'), $user->password)) {
            throw ValidationException::withMessages(['nip' => 'NIP atau password salah.']);
        }

        if (! $user->is_active || $user->employee === null || ! $user->employee->is_active) {
            throw ValidationException::withMessages(['nip' => 'Akun Anda tidak aktif. Hubungi admin.']);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken($request->input('device_name', 'mobile'))->plainTextToken;

        return response()->json([
            'token' => $token,
            'employee' => new EmployeeProfileResource($user->employee->load(['position', 'department', 'branch', 'area', 'supervisor'])),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
