<?php

namespace App\Support;

/**
 * Format rupiah bulat, mis. 1234567 → "Rp 1.234.567".
 */
class Money
{
    public static function format(?int $amount, bool $withSymbol = true): string
    {
        $amount ??= 0;
        $formatted = number_format(abs($amount), 0, ',', '.');

        return ($amount < 0 ? '-' : '').($withSymbol ? 'Rp '.$formatted : $formatted);
    }
}
