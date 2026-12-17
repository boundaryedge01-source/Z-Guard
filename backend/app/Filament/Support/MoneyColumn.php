<?php

namespace App\Filament\Support;

use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;

/**
 * Kolom dan entri rupiah untuk nominal terenkripsi (dijumlah di PHP, tidak bisa diurutkan di SQL).
 */
class MoneyColumn
{
    public static function make(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->alignEnd()
            ->formatStateUsing(fn (mixed $state): string => $state === null ? '-' : Money::format((int) $state));
    }

    public static function entry(string $name, string $label): TextEntry
    {
        return TextEntry::make($name)
            ->label($label)
            ->formatStateUsing(fn (mixed $state): string => $state === null ? '-' : Money::format((int) $state));
    }

    /**
     * Rupiah tanpa "Rp" untuk tabel laporan: 1.250.000; kosong bila nol.
     */
    public static function plain(int $amount, bool $blankZero = true): string
    {
        if ($amount === 0 && $blankZero) {
            return '';
        }

        return ($amount < 0 ? '(' : '').number_format(abs($amount), 0, ',', '.').($amount < 0 ? ')' : '');
    }
}
