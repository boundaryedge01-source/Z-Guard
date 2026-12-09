<?php

namespace App\Models;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\RequestType;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_id', 'last_working_date', 'reason', 'attachment_path', 'submitted_by'])]
class Resignation extends Model implements Approvable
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
            'last_working_date' => 'date',
            'applied_at' => 'datetime',
        ];
    }

    public function requestType(): RequestType
    {
        return RequestType::Resignation;
    }

    public function summary(): string
    {
        return 'Hari kerja terakhir '.DateRange::format($this->last_working_date);
    }
}
