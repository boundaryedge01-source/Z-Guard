<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Data awal setiap database tenant baru: role & permission, master data, data penggajian, alur approval bawaan, serta bagan akun dan kategori aset.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            MasterDataSeeder::class,
            PayrollDefaultsSeeder::class,
            ApprovalFlowSeeder::class,
            LedgerDefaultsSeeder::class,
        ]);
    }
}
