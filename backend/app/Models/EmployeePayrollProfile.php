<?php

namespace App\Models;

use App\Enums\PtkpStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'ptkp_status', 'bpjs_kesehatan', 'bpjs_ketenagakerjaan', 'bpjs_jp', 'payroll_active'])]
class EmployeePayrollProfile extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'ptkp_status' => 'TK/0',
        'bpjs_kesehatan' => true,
        'bpjs_ketenagakerjaan' => true,
        'bpjs_jp' => true,
        'payroll_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ptkp_status' => PtkpStatus::class,
            'bpjs_kesehatan' => 'boolean',
            'bpjs_ketenagakerjaan' => 'boolean',
            'bpjs_jp' => 'boolean',
            'payroll_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
