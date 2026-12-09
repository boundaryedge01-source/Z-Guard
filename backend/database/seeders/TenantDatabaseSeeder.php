<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Data awal setiap database tenant baru: role & permission, master data, dan alur approval bawaan.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            MasterDataSeeder::class,
            ApprovalFlowSeeder::class,
        ]);
    }
}
