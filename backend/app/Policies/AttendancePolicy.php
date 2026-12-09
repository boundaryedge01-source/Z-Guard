<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Absensi dibuat dari aplikasi mobile; admin hanya melihat dan mengoreksi.
 */
class AttendancePolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'attendances.view';
    }

    protected function managePermission(): string
    {
        return 'attendances.manage';
    }

    /**
     * @param  Attendance  $model
     */
    public function view(User $user, Model $model): bool
    {
        if (! $this->canView($user)) {
            return false;
        }

        if ($user->isScopedToTeam()) {
            return $model->employee()->where('supervisor_id', $user->employee_id)->exists();
        }

        return true;
    }

    public function create(User $user): bool
    {
        return false;
    }
}
