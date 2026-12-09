<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class SuperadminSeeder extends Seeder
{
    /**
     * Akun superadmin awal. Ganti password setelah login pertama.
     */
    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => env('SUPERADMIN_EMAIL', 'admin@zguard.local')],
            [
                'name' => 'Superadmin',
                'password' => env('SUPERADMIN_PASSWORD', 'password'),
            ],
        );

        $user->assignRole(User::ROLE_SUPERADMIN);
    }
}
