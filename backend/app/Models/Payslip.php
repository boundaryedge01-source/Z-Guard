<?php

namespace App\Models;

use App\Casts\Encrypted;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Slip gaji satu pegawai pada satu periode. Semua nominal dan rincian perhitungan terenkripsi.
 *
 * @property array<string, mixed>|null $snapshot
 */
#[Fillable(['payroll_period_id', 'employee_id', 'gross', 'deductions', 'net', 'tax_bruto', 'pph21', 'bpjs_employee', 'bpjs_company', 'snapshot', 'viewed_at'])]
class Payslip extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        $money = Encrypted::class.':integer';

        return [
            'gross' => $money,
            'deductions' => $money,
            'net' => $money,
            'tax_bruto' => $money,
            'pph21' => $money,
            'bpjs_employee' => $money,
            'bpjs_company' => $money,
            'snapshot' => Encrypted::class.':array',
            'viewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PayrollPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return HasMany<PayslipItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PayslipItem::class)->orderBy('sort');
    }

    /**
     * Slip yang sudah dirilis ke pegawai (periode dirilis atau dikunci).
     *
     * @param  Builder<static>  $query
     */
    public function scopeReleased(Builder $query): void
    {
        $query->whereHas('period', fn (Builder $period) => $period->whereIn('status', ['released', 'locked']));
    }

    /**
     * @return list<string>
     */
    public function warnings(): array
    {
        return array_values($this->snapshot['warnings'] ?? []);
    }
}
