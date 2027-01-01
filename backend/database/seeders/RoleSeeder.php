<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Daftar permission per modul.
     *
     * @var list<string>
     */
    public const PERMISSIONS = [
        'dashboard.view',
        'master_data.manage',
        'employees.view',
        'employees.manage',
        'employees.sensitive',
        'attendances.view',
        'attendances.manage',
        'admins.manage',
        'settings.manage',
        'requests.view',
        'requests.manage',
        'approval_flows.manage',
        'payroll.view',
        'payroll.manage',
        'finance.view',
        'finance.manage',
        'assets.view',
        'assets.manage',
        'patrol.view',
        'patrol.manage',
        'reports.view',
        'reports.manage',
    ];

    /**
     * Seed roles dan permission. Superadmin mendapat semua akses lewat Gate::before.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $rolePermissions = [
            User::ROLE_SUPERADMIN => self::PERMISSIONS,
            User::ROLE_ADMIN_HR => [
                'dashboard.view', 'master_data.manage', 'employees.view', 'employees.manage', 'employees.sensitive',
                'attendances.view', 'attendances.manage', 'requests.view', 'requests.manage', 'approval_flows.manage',
                'assets.view', 'assets.manage', 'patrol.view', 'patrol.manage', 'reports.view', 'reports.manage',
            ],
            // Nominal gaji hanya untuk Admin Payroll (dan superadmin); Admin HR & supervisor tidak melihat gaji.
            User::ROLE_ADMIN_PAYROLL => [
                'dashboard.view', 'employees.view', 'employees.sensitive', 'attendances.view', 'requests.view',
                'payroll.view', 'payroll.manage',
            ],
            // Keuangan: pembukuan, realisasi pengeluaran, dan aset. Tidak melihat rincian gaji maupun pengajuan cuti/sakit.
            User::ROLE_FINANCE => [
                'dashboard.view', 'finance.view', 'finance.manage', 'assets.view', 'assets.manage',
            ],
            // Atasan/Danru: memantau patroli dan menanggapi laporan pos anak buahnya.
            User::ROLE_SUPERVISOR => [
                'dashboard.view', 'employees.view', 'attendances.view', 'requests.view', 'patrol.view', 'reports.view', 'reports.manage',
            ],
            User::ROLE_PEGAWAI => [],
        ];

        foreach ($rolePermissions as $roleName => $permissions) {
            Role::findOrCreate($roleName, 'web')->syncPermissions($permissions);
        }
    }
}
