<?php

namespace App\Domain\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Models\AttendanceCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Koreksi absensi disetujui: perbarui atau buat data absensi sesuai pengajuan.
 */
class ApplyApprovedCorrection implements ApprovalHandler
{
    public function __construct(private AttendanceCorrectionService $corrections) {}

    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var AttendanceCorrection $request */
        $this->corrections->apply($request, $actor);
    }
}
