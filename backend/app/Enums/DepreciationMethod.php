<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasLabel;

enum DepreciationMethod: string implements HasLabel
{
    use LabelledEnum;

    case StraightLine = 'straight_line';
    case Declining = 'declining';
    /** Tanah: tidak disusutkan. */
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::StraightLine => 'Garis lurus',
            self::Declining => 'Saldo menurun',
            self::None => 'Tidak disusutkan',
        };
    }
}
