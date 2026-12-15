<?php

namespace App\Policies;

use App\Domain\Approvals\ApprovalService;
use App\Models\ApprovalStep;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Periode gaji: Admin Payroll, ditambah approver penggajian (Admin HR, Direktur) untuk periode yang mereka proses.
 */
class PayrollPeriodPolicy extends PayrollPolicy
{
    public function view(User $user, Model $model): bool
    {
        /** @var PayrollPeriod $model */
        return $this->canView($user) || ($user->is_active && $this->isApprover($user, $model));
    }

    public function update(User $user, Model $model): bool
    {
        return false;
    }

    public function delete(User $user, Model $model): bool
    {
        /** @var PayrollPeriod $model */
        return $this->canManage($user) && $model->status->isEditable();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function isApprover(User $user, PayrollPeriod $period): bool
    {
        $pending = $period->pendingRun();
        if ($pending !== null && app(ApprovalService::class)->canAct($pending, $user)) {
            return true;
        }

        return ApprovalStep::query()
            ->where('approvable_type', (new PayrollRun)->getMorphClass())
            ->whereIn('approvable_id', $period->runs()->select('id'))
            ->where('acted_by', $user->id)
            ->exists();
    }
}
