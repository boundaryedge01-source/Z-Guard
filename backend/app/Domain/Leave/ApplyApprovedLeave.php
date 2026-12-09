<?php

namespace App\Domain\Leave;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Izin/cuti disetujui: isi absensi setiap hari yang dihitung dengan status izin/sakit/cuti.
 * Hari yang sudah ada absen masuknya tidak ditimpa.
 */
class ApplyApprovedLeave implements ApprovalHandler
{
    public function __construct(private LeaveRequestService $leaves) {}

    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var LeaveRequest $request */
        $request->loadMissing('leaveType');
        $status = AttendanceStatus::tryFrom($request->leaveType->attendance_status) ?? AttendanceStatus::Izin;
        $note = sprintf('%s (pengajuan #%d)', $request->leaveType->name, $request->id);

        foreach ($this->leaves->countedDates($request->start_date, $request->end_date) as $date) {
            $attendance = Attendance::query()
                ->where('employee_id', $request->employee_id)
                ->whereDate('work_date', $date->toDateString())
                ->first();

            if ($attendance?->check_in_at !== null) {
                continue;
            }

            if ($attendance !== null) {
                $attendance->update(['status' => $status, 'note' => $note, 'late_minutes' => 0]);

                continue;
            }

            Attendance::query()->create([
                'employee_id' => $request->employee_id,
                'work_date' => $date->toDateString(),
                'status' => $status,
                'note' => $note,
            ]);
        }
    }

    /**
     * Pengajuan izin yang disetujui dan mencakup tanggal kerja tertentu.
     */
    public static function approvedOn(int $employeeId, string $date): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->with('leaveType')
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();
    }
}
