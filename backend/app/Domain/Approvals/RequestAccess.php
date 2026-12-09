<?php

namespace App\Domain\Approvals;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Siapa yang boleh melihat detail dan lampiran sebuah pengajuan.
 */
class RequestAccess
{
    public function __construct(private ApprovalService $approvals) {}

    public function canView(User $user, Model&Approvable $request): bool
    {
        if ($user->employee_id !== null && $user->employee_id === $request->employee_id) {
            return true;
        }

        if ($user->can('view', $request)) {
            return true;
        }

        return $this->isApprover($user, $request);
    }

    /**
     * Approver langkah yang sedang aktif atau yang pernah memproses pengajuan ini.
     */
    public function isApprover(User $user, Model&Approvable $request): bool
    {
        return $this->approvals->canAct($request, $user)
            || $request->approvalSteps()->where('acted_by', $user->id)->exists();
    }
}
