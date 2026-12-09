<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmployeePolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'employees.view';
    }

    protected function managePermission(): string
    {
        return 'employees.manage';
    }

    /**
     * Supervisor hanya boleh melihat anggota timnya sendiri.
     *
     * @param  Employee  $model
     */
    public function view(User $user, Model $model): bool
    {
        if (! $this->canView($user)) {
            return false;
        }

        if ($user->isScopedToTeam()) {
            return $model->supervisor_id !== null && $model->supervisor_id === $user->employee_id;
        }

        return true;
    }
}
