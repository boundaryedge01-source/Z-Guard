<?php

namespace App\Policies;

use App\Domain\Approvals\ApprovalService;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Policy semua jenis pengajuan di web admin. Supervisor hanya melihat pengajuan timnya,
 * kecuali pengajuan yang sedang menunggu keputusannya.
 */
class RequestPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'requests.view';
    }

    protected function managePermission(): string
    {
        return 'requests.manage';
    }

    public function view(User $user, Model $model): bool
    {
        if (! $this->canView($user)) {
            return false;
        }

        if ($user->isScopedToTeam()) {
            return $model->employee?->supervisor_id === $user->employee_id
                || app(ApprovalService::class)->canAct($model, $user);
        }

        return true;
    }

    /**
     * Ubah hanya selama belum ada approver yang menyetujui.
     */
    public function update(User $user, Model $model): bool
    {
        return $this->canManage($user) && $model->isEditable();
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
