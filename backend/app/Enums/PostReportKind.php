<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis laporan pos. Permintaan barang memakai tabel sendiri (lewat alur approval).
 */
enum PostReportKind: string implements HasColor, HasLabel
{
    case Info = 'info';
    case Finding = 'finding';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Informasi',
            self::Finding => 'Temuan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Info => 'info',
            self::Finding => 'danger',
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
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
