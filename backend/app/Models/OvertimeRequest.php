<?php

namespace App\Models;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\OvertimeDayType;
use App\Enums\RequestType;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_id', 'work_date', 'start_at', 'end_at', 'minutes', 'day_type', 'reason', 'attachment_path', 'submitted_by'])]
class OvertimeRequest extends Model implements Approvable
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
            'work_date' => 'date',
            'start_at' => 'immutable_datetime',
            'end_at' => 'immutable_datetime',
            'minutes' => 'integer',
            'day_type' => OvertimeDayType::class,
        ];
    }

    public function requestType(): RequestType
    {
        return RequestType::Overtime;
    }

    public function summary(): string
    {
        return sprintf('%s, %s-%s (%s jam)', DateRange::format($this->work_date), $this->start_at->format('H:i'), $this->end_at->format('H:i'), $this->hoursLabel());
    }

    public function hoursLabel(): string
    {
        return rtrim(rtrim(number_format($this->minutes / 60, 2, ',', ''), '0'), ',');
    }
}
