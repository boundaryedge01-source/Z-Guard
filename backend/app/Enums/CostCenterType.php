<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasLabel;

enum CostCenterType: string implements HasLabel
{
    use LabelledEnum;

    case Client = 'client';
    case Area = 'area';
    case Department = 'department';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'Klien',
            self::Area => 'Area',
            self::Department => 'Divisi',
            self::General => 'Umum',
        };
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::Client => 'KLN',
            self::Area => 'AREA',
            self::Department => 'DIV',
            self::General => 'UMUM',
        };
    }
}
