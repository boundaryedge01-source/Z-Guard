<?php

namespace App\Policies;

use App\Models\User;

/**
 * Pengajuan pengeluaran: dilihat pemegang izin aset/keuangan dan pengelola pengajuan.
 * Supervisor tetap hanya melihat pengajuan timnya atau yang menunggu keputusannya.
 */
class ExpenditurePolicy extends RequestPolicy
{
    protected function canView(User $user): bool
    {
        return parent::canView($user) || ($user->is_active && $user->can('assets.view'));
    }

    protected function canManage(User $user): bool
    {
        return parent::canManage($user) || ($user->is_active && $user->can('assets.manage'));
    }
}
