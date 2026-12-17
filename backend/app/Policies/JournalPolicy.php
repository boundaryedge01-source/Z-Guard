<?php

namespace App\Policies;

use App\Domain\Approvals\RequestAccess;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Jurnal: dilihat Keuangan, dan oleh approver jurnal manual (mis. Direktur) untuk jurnal yang ia proses.
 * Jurnal yang sudah diposting tidak pernah diubah atau dihapus; koreksi lewat jurnal balik.
 */
class JournalPolicy extends FinancePolicy
{
    public function view(User $user, Model $model): bool
    {
        /** @var Journal $model */
        return $this->canView($user) || ($user->is_active && app(RequestAccess::class)->isApprover($user, $model));
    }

    public function update(User $user, Model $model): bool
    {
        /** @var Journal $model */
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
