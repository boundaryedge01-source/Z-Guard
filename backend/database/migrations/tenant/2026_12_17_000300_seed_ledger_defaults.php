<?php

use Database\Seeders\LedgerDefaultsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Tenant yang sudah berjalan mendapat role Keuangan, permission pembukuan & aset, bagan akun bawaan,
 * kategori aset/pengeluaran, dan alur approval pengeluaran/jurnal. Tenant baru mendapatkannya dari TenantDatabaseSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Role::query()->exists()) {
            return;
        }

        (new RoleSeeder)->run();
        (new LedgerDefaultsSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
