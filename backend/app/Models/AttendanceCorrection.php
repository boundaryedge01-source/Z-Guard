<?php

namespace App\Models;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\AttendanceStatus;
use App\Enums\RequestType;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_id', 'work_date', 'attendance_id', 'shift_id', 'requested_status',
    'requested_check_in', 'requested_check_out', 'reason', 'attachment_path', 'submitted_by',
])]
class AttendanceCorrection extends Model implements Approvable
{
    use HasApprovalWorkflow;

    /**
     * Status kehadiran yang boleh diajukan lewat koreksi; izin/sakit/cuti memakai pengajuan izin.
     *
     * @var list<AttendanceStatus>
     */
    public const ALLOWED_STATUSES = [AttendanceStatus::Hadir, AttendanceStatus::Libur];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->approvalCasts(),
            'work_date' => 'date',
            'requested_status' => AttendanceStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function requestType(): RequestType
    {
        return RequestType::AttendanceCorrection;
    }

    public function summary(): string
    {
        $times = collect([$this->requested_check_in, $this->requested_check_out])
            ->filter()
            ->map(fn (string $time): string => substr($time, 0, 5))
            ->implode('-');

        return sprintf('%s menjadi %s%s', DateRange::format($this->work_date), $this->requested_status->label(), $times ? " ({$times})" : '');
    }
}
