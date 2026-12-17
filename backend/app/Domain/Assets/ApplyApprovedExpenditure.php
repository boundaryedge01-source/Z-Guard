<?php

namespace App\Domain\Assets;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Models\Expenditure;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengeluaran disetujui penuh: siap direalisasikan Keuangan. CAPEX langsung tercatat sebagai aset "menunggu diterima".
 */
class ApplyApprovedExpenditure implements ApprovalHandler
{
    public function __construct(private ExpenditureService $expenditures) {}

    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var Expenditure $request */
        $this->expenditures->createPendingAssets($request);
    }
}
