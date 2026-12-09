<?php

namespace App\Policies;

/**
 * Policy untuk semua tabel master data (cabang, departemen, jabatan, klien, area, shift, libur, jenis izin).
 */
class MasterDataPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'master_data.manage';
    }

    protected function managePermission(): string
    {
        return 'master_data.manage';
    }
}
