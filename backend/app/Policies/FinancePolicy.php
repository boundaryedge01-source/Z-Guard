<?php

namespace App\Policies;

/**
 * Data pembukuan (akun, periode buku, pusat biaya, saldo awal): Keuangan dan superadmin.
 */
class FinancePolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'finance.view';
    }

    protected function managePermission(): string
    {
        return 'finance.manage';
    }
}
