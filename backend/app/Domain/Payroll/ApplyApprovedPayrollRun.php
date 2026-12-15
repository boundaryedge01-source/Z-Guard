<?php

namespace App\Domain\Payroll;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Domain\Approvals\HandlesRejection;
use App\Enums\PayrollPeriodStatus;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Persetujuan penggajian: periode menjadi "disetujui" dan siap dirilis. Bila ditolak, periode bisa dihitung ulang.
 */
class ApplyApprovedPayrollRun implements ApprovalHandler, HandlesRejection
{
    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var PayrollRun $request */
        $request->period->update(['status' => PayrollPeriodStatus::Approved, 'approved_at' => now()]);
    }

    public function rejected(Model&Approvable $request): void
    {
        /** @var PayrollRun $request */
        if ($request->period->status === PayrollPeriodStatus::Pending) {
            $request->period->update(['status' => PayrollPeriodStatus::Calculated]);
        }
    }
}
