<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\JournalState;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Jurnal umum. Jurnal otomatis langsung diposting; jurnal manual melewati approval Finance → Direktur.
 *
 * `state` = status pembukuan; `status` = status approval (hanya jurnal manual).
 */
#[Fillable([
    'number', 'date', 'fiscal_period_id', 'state', 'source_type', 'source_id', 'source_key', 'description',
    'reversal_of_id', 'posted_at', 'posted_by', 'voided_at', 'void_reason',
    'employee_id', 'reason', 'attachment_path', 'submitted_by',
])]
class Journal extends Model implements Approvable
{
    use HasApprovalWorkflow;

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_OPENING = 'opening';

    public const SOURCE_PAYROLL = 'payroll';

    public const SOURCE_SALARY_PAID = 'salary_paid';

    public const SOURCE_REMITTANCE = 'remittance';

    public const SOURCE_LOAN = 'loan';

    public const SOURCE_EXPENDITURE = 'expenditure';

    public const SOURCE_ASSET = 'asset';

    public const SOURCE_DEPRECIATION = 'depreciation';

    public const SOURCE_DISPOSAL = 'disposal';

    public const SOURCE_REVERSAL = 'reversal';

    public const SOURCE_YEAR_CLOSE = 'year_close';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'state' => 'draft',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->approvalCasts(),
            'status' => RequestStatus::class,
            'state' => JournalState::class,
            'date' => 'immutable_date',
            'description' => Encrypted::class,
            'void_reason' => Encrypted::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
            'source_id' => 'integer',
        ];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return BelongsTo<FiscalPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class, 'fiscal_period_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'reversal_of_id');
    }

    /**
     * @return HasOne<Journal, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(Journal::class, 'reversal_of_id');
    }

    public function requestType(): RequestType
    {
        return RequestType::Journal;
    }

    public function summary(): string
    {
        return sprintf('Jurnal manual %s, %s', $this->date->format('d/m/Y'), Money::format($this->totalDebit()));
    }

    public function totalDebit(): int
    {
        return (int) $this->lines->sum('debit');
    }

    public function totalCredit(): int
    {
        return (int) $this->lines->sum('credit');
    }

    public function isPosted(): bool
    {
        return $this->state === JournalState::Posted;
    }

    public function sourceLabel(): string
    {
        return match ($this->source_type) {
            self::SOURCE_MANUAL => 'Manual',
            self::SOURCE_OPENING => 'Saldo awal',
            self::SOURCE_PAYROLL => 'Penggajian',
            self::SOURCE_SALARY_PAID => 'Pembayaran gaji',
            self::SOURCE_REMITTANCE => 'Setoran BPJS/PPh 21',
            self::SOURCE_LOAN => 'Pencairan kasbon',
            self::SOURCE_EXPENDITURE => 'Realisasi pengeluaran',
            self::SOURCE_ASSET => 'Perolehan aset',
            self::SOURCE_DEPRECIATION => 'Penyusutan',
            self::SOURCE_DISPOSAL => 'Pelepasan aset',
            self::SOURCE_REVERSAL => 'Jurnal balik',
            self::SOURCE_YEAR_CLOSE => 'Tutup tahun',
            default => (string) $this->source_type,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function sourceOptions(): array
    {
        $journal = new self;
        $options = [];
        foreach ([self::SOURCE_MANUAL, self::SOURCE_OPENING, self::SOURCE_PAYROLL, self::SOURCE_SALARY_PAID, self::SOURCE_REMITTANCE,
            self::SOURCE_LOAN, self::SOURCE_EXPENDITURE, self::SOURCE_ASSET, self::SOURCE_DEPRECIATION, self::SOURCE_DISPOSAL,
            self::SOURCE_REVERSAL, self::SOURCE_YEAR_CLOSE] as $source) {
            $journal->source_type = $source;
            $options[$source] = $journal->sourceLabel();
        }

        return $options;
    }
}
