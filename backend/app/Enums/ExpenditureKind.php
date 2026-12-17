<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasLabel;

enum ExpenditureKind: string implements HasLabel
{
    use LabelledEnum;

    /** Belanja modal: menjadi aset tetap dan disusutkan. */
    case Capex = 'capex';
    /** Belanja operasional: langsung menjadi beban. */
    case Opex = 'opex';

    public function label(): string
    {
        return match ($this) {
            self::Capex => 'CAPEX (aset)',
            self::Opex => 'OPEX (operasional)',
        };
    }
}
