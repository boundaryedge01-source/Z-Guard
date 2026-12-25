<?php

namespace Database\Seeders\Concerns;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalService;
use App\Enums\ApprovalStepStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

trait ApprovesDemoRequests
{
    /**
     * Setujui semua langkah yang tersisa oleh orang yang berhak (cadangan: superadmin).
     */
    private function approveAll(Model&Approvable $request, User $fallback): void
    {
        $approvals = app(ApprovalService::class);
        while ($step = $request->approvalSteps()->where('status', ApprovalStepStatus::Pending->value)->first()) {
            $approver = $approvals->approversFor($step)->first(fn (User $user): bool => ! $user->hasRole(User::ROLE_SUPERADMIN)) ?? $fallback;
            $approvals->approve($request, $approver, 'Disetujui');
            $request->refresh();
        }
    }
}
