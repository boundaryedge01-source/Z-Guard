<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalAmount;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\ExpenditureKind;
use App\Enums\PaymentMethod;
use App\Enums\RequestType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pengajuan pengeluaran CAPEX/OPEX. Setelah disetujui, Finance mencatat realisasinya ke jurnal.
 *
 * @property list<array{name: string, qty: int, price: int}> $items
 */
#[Fillable([
    'employee_id', 'kind', 'expenditure_category_id', 'cost_center_id', 'vendor', 'items', 'amount', 'reason',
    'attachment_path', 'submitted_by',
    'realized_on', 'actual_amount', 'payment_method', 'paid_from_account_id', 'receipt_path', 'journal_id', 'realized_by',
])]
class Expenditure extends Model implements Approvable, HasApprovalAmount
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
            'kind' => ExpenditureKind::class,
            'items' => Encrypted::class.':array',
            'amount' => Encrypted::class.':integer',
            'actual_amount' => Encrypted::class.':integer',
            'payment_method' => PaymentMethod::class,
            'realized_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<ExpenditureCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenditureCategory::class, 'expenditure_category_id');
    }

    /**
     * @return BelongsTo<CostCenter, $this>
     */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function paidFromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    /**
     * @return HasMany<Asset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function requestType(): RequestType
    {
        return RequestType::Expenditure;
    }

    public function summary(): string
    {
        return sprintf('%s %s, %s', $this->kind === ExpenditureKind::Capex ? 'CAPEX' : 'OPEX', $this->category?->name ?? '-', Money::format($this->amount));
    }

    public function approvalAmount(): int
    {
        return (int) $this->amount;
    }

    public function approvalKind(): ?string
    {
        return $this->kind?->value;
    }

    public function isRealized(): bool
    {
        return $this->journal_id !== null;
    }

    /**
     * Total item: jumlah × harga satuan.
     *
     * @param  iterable<array{qty?: mixed, price?: mixed}>  $items
     */
    public static function totalOf(iterable $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += max(0, (int) ($item['qty'] ?? 0)) * max(0, (int) ($item['price'] ?? 0));
        }

        return $total;
    }
}
