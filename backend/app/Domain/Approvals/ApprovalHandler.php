<?php

namespace App\Domain\Approvals;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Menerapkan efek pengajuan setelah semua langkah approval disetujui.
 */
interface ApprovalHandler
{
    public function handle(Model&Approvable $request, User $actor): void;
}
