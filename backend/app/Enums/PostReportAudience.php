<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tujuan laporan: semua petugas di pos yang sama (beserta atasannya) atau atasan saja.
 */
enum PostReportAudience: string implements HasColor, HasLabel
{
    case AllPost = 'all_post';
    case Supervisor = 'supervisor';

    public function label(): string
    {
        return match ($this) {
            self::AllPost => 'Semua petugas pos',
            self::Supervisor => 'Atasan saja',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AllPost => 'info',
            self::Supervisor => 'gray',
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
