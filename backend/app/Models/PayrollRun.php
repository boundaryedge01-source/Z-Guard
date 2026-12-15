<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\RequestType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan persetujuan hasil hitung gaji satu periode. employee_id = pegawai pengaju (boleh kosong untuk akun admin).
 *
 * @property array{employees?: int, gross?: int, deductions?: int, net?: int, pph21?: int, bpjs_company?: int}|null $totals
 */
#[Fillable(['payroll_period_id', 'employee_id', 'reason', 'totals', 'submitted_by'])]
class PayrollRun extends Model implements Approvable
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
            'totals' => Encrypted::class.':array',
        ];
    }

    /**
     * @return BelongsTo<PayrollPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function requestType(): RequestType
    {
        return RequestType::PayrollRun;
    }

    public function summary(): string
    {
        $totals = $this->totals ?? [];

        return sprintf(
            'Gaji %s: %d pegawai, total dibayar %s',
            $this->period?->label() ?? '-',
            (int) ($totals['employees'] ?? 0),
            Money::format((int) ($totals['net'] ?? 0)),
        );
    }
}
