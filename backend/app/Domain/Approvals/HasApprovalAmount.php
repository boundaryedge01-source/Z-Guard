<?php

namespace App\Domain\Approvals;

/**
 * Pengajuan yang langkah approval-nya bergantung pada nominal dan jenis (CAPEX/OPEX).
 */
interface HasApprovalAmount
{
    public function approvalAmount(): int;

    public function approvalKind(): ?string;
}
