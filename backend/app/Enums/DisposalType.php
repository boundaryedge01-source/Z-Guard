<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasLabel;

enum DisposalType: string implements HasLabel
{
    use LabelledEnum;

    case Sold = 'sold';
    case Scrapped = 'scrapped';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Sold => 'Dijual',
            self::Scrapped => 'Dihapus / rusak total',
            self::Lost => 'Hilang',
        };
    }
}
