<?php

namespace App\Domain\Overtime;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Lembur disetujui: belum ada efek langsung. Jam dan jenis hari dibaca mesin hitung gaji (PayrollRunner).
 */
class ApplyApprovedOvertime implements ApprovalHandler
{
    public function handle(Model&Approvable $request, User $actor): void {}
}
