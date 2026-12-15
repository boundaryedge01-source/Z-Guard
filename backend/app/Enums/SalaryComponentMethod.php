<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SalaryComponentMethod: string implements HasLabel
{
    /** Nominal per bulan, diprorata bila pegawai masuk/keluar di tengah periode. */
    case Fixed = 'fixed';

    /** Nominal per hari hadir (contoh: uang makan, transport). */
    case Daily = 'daily';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Tetap per bulan',
            self::Daily => 'Per hari hadir',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $case): string => $case->label(), self::cases()),
        );
    }
}
