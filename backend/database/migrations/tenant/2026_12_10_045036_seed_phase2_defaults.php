<?php

use Database\Seeders\ApprovalFlowSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Tenant yang sudah berjalan sebelum Fase 2 mendapat permission, pengaturan, dan alur approval bawaan.
 * Tenant baru mendapatkannya dari TenantDatabaseSeeder, jadi migrasi ini hanya bekerja bila role sudah ada.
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
        (new ApprovalFlowSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
