<?php

use Database\Seeders\ApprovalFlowSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PayrollDefaultsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Tenant yang sudah berjalan mendapat permission penggajian, komponen & tarif bawaan, dan alur approval kasbon/payroll.
 * Tenant baru mendapatkannya dari TenantDatabaseSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Role::query()->exists()) {
            return;
        }

        (new RoleSeeder)->run();
        MasterDataSeeder::seedSettings();
        (new PayrollDefaultsSeeder)->run();
        (new ApprovalFlowSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
