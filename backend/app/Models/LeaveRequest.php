<?php

namespace App\Models;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\RequestType;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'leave_type_id', 'start_date', 'end_date', 'days', 'reason', 'attachment_path', 'submitted_by'])]
class LeaveRequest extends Model implements Approvable
{
    use HasApprovalWorkflow;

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
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function requestType(): RequestType
    {
        return RequestType::Leave;
    }

    public function summary(): string
    {
        return sprintf('%s, %d hari (%s)', $this->leaveType?->name ?? 'Izin', $this->days, DateRange::format($this->start_date, $this->end_date));
    }
}
