<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\RequestType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kasbon (pinjaman pegawai) yang dicicil lewat potongan gaji.
 */
#[Fillable(['employee_id', 'amount', 'tenor_months', 'reason', 'attachment_path', 'submitted_by'])]
class Loan extends Model implements Approvable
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
            'amount' => Encrypted::class.':integer',
            'tenor_months' => 'integer',
        ];
    }

    /**
     * @return HasMany<LoanInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('sequence');
    }

    public function requestType(): RequestType
    {
        return RequestType::Loan;
    }

    public function summary(): string
    {
        return sprintf('%s, dicicil %d bulan', Money::format($this->amount), $this->tenor_months);
    }

    /**
     * Sisa kasbon yang belum dipotong dari gaji.
     */
    public function outstanding(): int
    {
        return (int) $this->installments->whereNull('paid_at')->sum('amount');
    }
}
