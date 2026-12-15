<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis baris slip gaji: pendapatan, potongan, atau iuran yang dibayar perusahaan (informasi saja).
 */
enum SalaryComponentType: string implements HasColor, HasLabel
{
    case Earning = 'earning';
    case Deduction = 'deduction';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::Earning => 'Pendapatan',
            self::Deduction => 'Potongan',
            self::Company => 'Ditanggung perusahaan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Earning => 'success',
            self::Deduction => 'danger',
            self::Company => 'gray',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    /**
     * Pilihan untuk komponen gaji yang bisa diatur HR (tanpa iuran perusahaan).
     *
     * @return array<string, string>
     */
    public static function componentOptions(): array
    {
        return [self::Earning->value => self::Earning->label(), self::Deduction->value => self::Deduction->label()];
    }
}
