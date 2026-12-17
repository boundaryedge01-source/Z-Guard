<?php

namespace App\Enums;

use App\Enums\Concerns\LabelledEnum;
use Filament\Support\Contracts\HasLabel;

/**
 * Cara realisasi pengeluaran: dibayar langsung dari kas/bank atau dicatat sebagai utang ke vendor.
 */
enum PaymentMethod: string implements HasLabel
{
    use LabelledEnum;

    case Paid = 'paid';
    case Payable = 'payable';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Dibayar dari kas/bank',
            self::Payable => 'Utang ke vendor',
        };
    }
}
