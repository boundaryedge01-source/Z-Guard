<?php

namespace App\Policies;

/**
 * Data penggajian (komponen, tarif, slip): hanya Admin Payroll dan superadmin.
 */
class PayrollPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.manage';
    }
}
