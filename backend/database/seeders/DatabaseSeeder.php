<?php

namespace Database\Seeders;

use App\Models\Owner;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Seeder database pusat. Di luar produksi: akun pemilik demo dan tenant "demo" (demo.localhost) berisi data contoh.
 * Di produksi gunakan `php artisan zguard:owner-create` dan `php artisan zguard:tenant-create`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        Owner::query()->firstOrCreate(
            ['email' => env('OWNER_EMAIL', 'owner@zguard.local')],
            ['name' => 'Pemilik', 'password' => env('OWNER_PASSWORD', 'password')],
        );

        $tenant = Tenant::query()->find('demo') ?? Tenant::create([
            'id' => 'demo',
            'name' => 'PT. Zeta Karya CIGS',
            'brand_name' => 'Z-Guard',
        ]);

        // demo.localhost untuk browser; 10.0.2.2 = alamat komputer dari emulator Android (API_URL bawaan aplikasi).
        foreach (['demo', '10.0.2.2'] as $domain) {
            $tenant->domains()->firstOrCreate(['domain' => $domain]);
        }

        $tenant->run(fn () => $this->call([
            SuperadminSeeder::class,
            DemoSeeder::class,
        ]));
    }
}
