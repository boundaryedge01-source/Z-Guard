<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Policy dasar: akses baca & kelola ditentukan oleh dua permission spatie.
 * Superadmin selalu lolos lewat Gate::before di AppServiceProvider.
 */
abstract class PermissionPolicy
{
    /**
     * Permission untuk melihat data.
     */
    abstract protected function viewPermission(): string;

    /**
     * Permission untuk menambah, mengubah, dan menghapus data.
     */
    abstract protected function managePermission(): string;

    public function viewAny(User $user): bool
    {
        return $this->canView($user);
    }

    public function view(User $user, Model $model): bool
    {
        return $this->canView($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->canManage($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->canManage($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return $this->canManage($user);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function replicate(User $user, Model $model): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }

    protected function canView(User $user): bool
    {
        return $user->is_active
            && ($user->can($this->viewPermission()) || $user->can($this->managePermission()));
    }

    protected function canManage(User $user): bool
    {
        return $user->is_active && $user->can($this->managePermission());
    }
}
