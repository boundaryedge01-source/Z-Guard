<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Format tanggal singkat berbahasa Indonesia untuk ringkasan pengajuan.
 */
class DateRange
{
    public static function format(CarbonInterface $start, ?CarbonInterface $end = null): string
    {
        $start = $start->locale('id');

        if ($end === null || $start->isSameDay($end)) {
            return $start->translatedFormat('j M Y');
        }

        $end = $end->locale('id');
        if ($start->isSameMonth($end)) {
            return $start->translatedFormat('j').'-'.$end->translatedFormat('j M Y');
        }

        return $start->translatedFormat('j M').' - '.$end->translatedFormat('j M Y');
    }
}
