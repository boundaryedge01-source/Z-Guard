<?php

namespace App\Policies;

/**
 * Pengaturan alur approval per jenis pengajuan dan divisi.
 */
class ApprovalFlowPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'approval_flows.manage';
    }

    protected function managePermission(): string
    {
        return 'approval_flows.manage';
    }
}
