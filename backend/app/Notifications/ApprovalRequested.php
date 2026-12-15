<?php

namespace App\Notifications;

/**
 * Ke approver: ada pengajuan yang menunggu keputusannya.
 */
class ApprovalRequested extends RequestNotification
{
    public function title(): string
    {
        return 'Pengajuan menunggu persetujuan Anda';
    }

    public function body(): string
    {
        return sprintf('%s mengajukan %s: %s', $this->request->employee?->name ?? $this->request->submitter?->name ?? 'Admin', mb_strtolower($this->typeLabel()), $this->request->summary());
    }

    public function kind(): string
    {
        return 'approval_requested';
    }

    public function status(): string
    {
        return 'warning';
    }
}
