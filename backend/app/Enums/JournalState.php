<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status pembukuan jurnal. Jurnal yang sudah diposting tidak pernah diubah; koreksi lewat jurnal balik.
 */
enum JournalState: string implements HasColor, HasLabel
{
    use LabelledEnum;

    case Draft = 'draft';
    case Posted = 'posted';
    case Void = 'void';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf / menunggu persetujuan',
            self::Posted => 'Diposting',
            self::Void => 'Dibatalkan',
            self::Rejected => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Posted => 'success',
            self::Void, self::Rejected => 'gray',
        };
    }
}
