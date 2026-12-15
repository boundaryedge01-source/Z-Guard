<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Status PTKP pegawai (UU HPP) dan kategori tarif efektif rata-rata (PP 58/2023).
 */
enum PtkpStatus: string implements HasLabel
{
    case TK0 = 'TK/0';
    case TK1 = 'TK/1';
    case TK2 = 'TK/2';
    case TK3 = 'TK/3';
    case K0 = 'K/0';
    case K1 = 'K/1';
    case K2 = 'K/2';
    case K3 = 'K/3';

    public function label(): string
    {
        $married = str_starts_with($this->value, 'K/');
        $dependents = $this->dependents();

        return sprintf('%s – %s, %d tanggungan', $this->value, $married ? 'Kawin' : 'Tidak kawin', $dependents);
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function isMarried(): bool
    {
        return str_starts_with($this->value, 'K/');
    }

    public function dependents(): int
    {
        return (int) substr($this->value, -1);
    }

    /**
     * Kategori TER: A (TK/0, TK/1, K/0), B (TK/2, TK/3, K/1, K/2), C (K/3).
     */
    public function terCategory(): string
    {
        return match ($this) {
            self::TK0, self::TK1, self::K0 => 'A',
            self::TK2, self::TK3, self::K1, self::K2 => 'B',
            self::K3 => 'C',
        };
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
