<?php

namespace App\Policies;

use App\Models\PatrolRound;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Titik patroli dikelola admin; riwayat ronde hanya dibaca (supervisor: timnya saja).
 */
class PatrolPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'patrol.view';
    }

    protected function managePermission(): string
    {
        return 'patrol.manage';
    }

    public function view(User $user, Model $model): bool
    {
        if (! $this->canView($user)) {
            return false;
        }

        if ($model instanceof PatrolRound && $user->isScopedToTeam()) {
            return $model->employee()->where('supervisor_id', $user->employee_id)->exists();
        }

        return true;
    }
}
