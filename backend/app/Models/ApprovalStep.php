<?php

namespace App\Models;

use App\Enums\ApprovalStepStatus;
use App\Enums\ApproverType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'employee_id', 'sequence', 'approver_type', 'approver_user_id', 'position_id', 'department_id',
    'role_name', 'label', 'status', 'acted_by', 'is_override', 'note', 'acted_at',
])]
class ApprovalStep extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approver_type' => ApproverType::class,
            'status' => ApprovalStepStatus::class,
            'is_override' => 'boolean',
            'acted_at' => 'datetime',
            'sequence' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Pegawai yang mengajukan.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }
}
