<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmploymentStatus: string implements HasColor, HasLabel
{
    case Kontrak = 'kontrak';
    case Tetap = 'tetap';

    public function label(): string
    {
        return match ($this) {
            self::Kontrak => 'Kontrak',
            self::Tetap => 'Tetap',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Kontrak => 'warning',
            self::Tetap => 'success',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Kontrak->value => self::Kontrak->label(),
            self::Tetap->value => self::Tetap->label(),
        ];
    }
}
