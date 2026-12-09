<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'attendance_status', 'deducts_salary', 'requires_attachment', 'uses_leave_balance', 'quota_days', 'is_active'])]
class LeaveType extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deducts_salary' => 'boolean',
            'requires_attachment' => 'boolean',
            'uses_leave_balance' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
