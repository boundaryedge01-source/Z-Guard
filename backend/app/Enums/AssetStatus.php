<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AssetStatus: string implements HasColor, HasLabel
{
    use LabelledEnum;

    case PendingReceipt = 'pending_receipt';
    case Active = 'active';
    case Assigned = 'assigned';
    case Broken = 'broken';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::PendingReceipt => 'Menunggu diterima',
            self::Active => 'Tersedia',
            self::Assigned => 'Dipegang pegawai',
            self::Broken => 'Rusak',
            self::Disposed => 'Dilepas',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingReceipt => 'warning',
            self::Active => 'success',
            self::Assigned => 'info',
            self::Broken => 'danger',
            self::Disposed => 'gray',
        };
    }

    /**
     * Aset sudah tercatat di buku dan disusutkan tiap bulan.
     */
    public function isDepreciable(): bool
    {
        return in_array($this, [self::Active, self::Assigned, self::Broken], true);
    }
}
