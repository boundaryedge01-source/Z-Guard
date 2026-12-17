<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum FiscalPeriodStatus: string implements HasColor, HasLabel
{
    use LabelledEnum;

    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Closed => 'Ditutup',
        };
    }

    public function getColor(): string
    {
        return $this === self::Open ? 'success' : 'gray';
    }
}
