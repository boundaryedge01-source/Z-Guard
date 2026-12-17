<?php

namespace App\Policies;

/**
 * Aset, kategori aset/pengeluaran, dan anggaran: Keuangan, Admin HR (GA), dan superadmin.
 */
class AssetPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'assets.view';
    }

    protected function managePermission(): string
    {
        return 'assets.manage';
    }
}
