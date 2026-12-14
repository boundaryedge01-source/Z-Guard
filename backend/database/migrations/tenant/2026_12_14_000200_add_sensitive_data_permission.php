<?php

use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Permission baru employees.sensitive (lihat NIK, NPWP, BPJS, rekening) untuk tenant yang sudah berjalan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Role::query()->exists()) {
            (new RoleSeeder)->run();
        }
    }

    public function down(): void
    {
        //
    }
};
