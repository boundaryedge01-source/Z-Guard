<?php

namespace App\Domain\Employees;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Mengelola akun login aplikasi mobile pegawai (login memakai NIP).
 */
class EmployeeAccountService
{
    /**
     * Buat akun bila belum ada, atau samakan NIP/nama/status bila sudah ada.
     *
     * @return array{user: User, password: ?string} password berisi kata sandi baru bila akun baru dibuat
     */
    public function sync(Employee $employee, ?string $password = null): array
    {
        $user = $employee->user;

        if ($user === null) {
            $password = filled($password) ? $password : self::generatePassword();

            $user = User::create([
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'nip' => $employee->nip,
                'password' => $password,
                'is_active' => $employee->is_active,
            ]);
            $user->assignRole(User::ROLE_PEGAWAI);

            return ['user' => $user, 'password' => $password];
        }

        $user->update([
            'name' => $employee->name,
            'nip' => $employee->nip,
            'is_active' => $employee->is_active,
        ]);

        if (! $employee->is_active) {
            $user->tokens()->delete();
        }

        return ['user' => $user, 'password' => null];
    }

    /**
     * Ganti kata sandi pegawai dan keluarkan semua sesi aplikasinya.
     *
     * @return string kata sandi baru
     */
    public function resetPassword(Employee $employee, ?string $password = null): string
    {
        $password = filled($password) ? $password : self::generatePassword();
        $user = $this->sync($employee)['user'];

        $user->update(['password' => $password]);
        $user->tokens()->delete();

        return $password;
    }

    public static function generatePassword(): string
    {
        return Str::password(10, symbols: false);
    }
}
