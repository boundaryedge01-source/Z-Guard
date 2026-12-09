<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends PermissionPolicy
{
    protected function viewPermission(): string
    {
        return 'admins.manage';
    }

    protected function managePermission(): string
    {
        return 'admins.manage';
    }

    /**
     * Admin tidak boleh menghapus akunnya sendiri.
     *
     * @param  User  $model
     */
    public function delete(User $user, Model $model): bool
    {
        return $this->canManage($user) && ! $user->is($model);
    }
}
