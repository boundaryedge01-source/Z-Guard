<?php

namespace App\Policies;

/**
 * Penyesuaian saldo cuti tahunan oleh HR.
 */
class LeaveBalancePolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'requests.view';
    }

    protected function managePermission(): string
    {
        return 'requests.manage';
    }
}
