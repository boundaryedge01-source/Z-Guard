<?php

namespace App\Policies;

use App\Models\PostReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Laporan pos dibuat dari aplikasi; web admin membaca, memberi perintah, dan menutup.
 */
class PostReportPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'reports.view';
    }

    protected function managePermission(): string
    {
        return 'reports.manage';
    }

    /**
     * @param  PostReport  $model
     */
    public function view(User $user, Model $model): bool
    {
        if (! $this->canView($user)) {
            return false;
        }

        if ($user->isScopedToTeam()) {
            return $model->employee?->supervisor_id === $user->employee_id;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return false;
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
