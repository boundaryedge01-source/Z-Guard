<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasLabel;

enum AccountType: string implements HasLabel
{
    use LabelledEnum;

    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Aset',
            self::Liability => 'Kewajiban',
            self::Equity => 'Ekuitas',
            self::Revenue => 'Pendapatan',
            self::Expense => 'Beban',
        };
    }

    /**
     * Sisi saldo normal: aset & beban di debit, sisanya di kredit.
     */
    public function normalBalance(): string
    {
        return in_array($this, [self::Asset, self::Expense], true) ? 'debit' : 'credit';
    }

    /**
     * Akun laba rugi yang ditutup ke laba ditahan di akhir tahun.
     */
    public function isProfitAndLoss(): bool
    {
        return in_array($this, [self::Revenue, self::Expense], true);
    }
}
