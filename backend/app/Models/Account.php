<?php

namespace App\Models;

use App\Enums\AccountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * Akun pada bagan akun (chart of accounts).
 */
#[Fillable(['code', 'name', 'type', 'normal_balance', 'parent_id', 'is_postable', 'system_key', 'is_active'])]
class Account extends Model
{
    /** Kunci akun sistem yang dipakai posting otomatis. */
    public const CASH = 'cash';

    public const BANK = 'bank';

    public const TRADE_RECEIVABLE = 'trade_receivable';

    public const EMPLOYEE_RECEIVABLE = 'employee_receivable';

    public const FIXED_ASSET = 'fixed_asset';

    public const ACCUMULATED_DEPRECIATION = 'accumulated_depreciation';

    public const SALARY_PAYABLE = 'salary_payable';

    public const BPJS_PAYABLE = 'bpjs_payable';

    public const PPH21_PAYABLE = 'pph21_payable';

    public const OTHER_PAYROLL_PAYABLE = 'other_payroll_payable';

    public const TRADE_PAYABLE = 'trade_payable';

    public const RETAINED_EARNINGS = 'retained_earnings';

    public const CURRENT_EARNINGS = 'current_earnings';

    public const OPENING_EQUITY = 'opening_equity';

    public const SERVICE_REVENUE = 'service_revenue';

    public const SALARY_EXPENSE = 'salary_expense';

    public const BPJS_EXPENSE = 'bpjs_expense';

    public const DEPRECIATION_EXPENSE = 'depreciation_expense';

    public const OPERATING_EXPENSE = 'operating_expense';

    public const DISPOSAL_GAIN_LOSS = 'disposal_gain_loss';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_postable' => true,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_postable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Account $account): void {
            // Akun lawan (mis. akumulasi penyusutan) boleh punya saldo normal berlawanan dengan tipenya.
            $account->normal_balance ??= $account->type->normalBalance();
        });

        static::deleting(function (Account $account): void {
            if ($account->system_key !== null || $account->lines()->exists()) {
                throw new RuntimeException('Akun sistem atau akun yang sudah punya transaksi tidak bisa dihapus. Nonaktifkan saja.');
            }
        });
    }

    /**
     * Akun sistem berdasarkan kuncinya; wajib ada (dibuat seeder bawaan).
     */
    public static function system(string $key): self
    {
        $account = static::query()->where('system_key', $key)->first();
        if ($account === null) {
            throw new RuntimeException("Akun sistem \"{$key}\" belum ada di bagan akun.");
        }

        return $account;
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopePostable(Builder $query): void
    {
        $query->where('is_postable', true)->where('is_active', true);
    }

    public function isDebitNormal(): bool
    {
        return ($this->normal_balance ?? $this->type->normalBalance()) === 'debit';
    }

    public function label(): string
    {
        return $this->code.' '.$this->name;
    }

    /**
     * Pilihan akun yang bisa diposting untuk form, "1101 Kas".
     *
     * @return array<int, string>
     */
    public static function postableOptions(?AccountType $type = null): array
    {
        return static::query()->postable()
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type->value))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
            ->all();
    }
}
