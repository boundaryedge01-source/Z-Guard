<?php

namespace App\Domain\Overtime;

use App\Enums\OvertimeDayType;

/**
 * Rincian pengali upah lembur (PP 35/2021 & Kepmenakertrans 102/2004). Hanya informasi; dihitung ke rupiah di Fase 4.
 *
 * Hari kerja: jam pertama 1,5x, jam berikutnya 2x.
 * Hari istirahat/libur resmi (6 hari kerja/minggu): 7 jam pertama 2x, jam ke-8 3x, jam ke-9 dst 4x.
 * Hari istirahat/libur resmi (5 hari kerja/minggu): 8 jam pertama 2x, jam ke-9 3x, jam ke-10 dst 4x.
 */
class OvertimeCalculator
{
    /**
     * @return list<array{hours: float, multiplier: float}>
     */
    public static function breakdown(int $minutes, OvertimeDayType $dayType, int $workdaysPerWeek = 6): array
    {
        $hours = $minutes / 60;

        $tiers = match ($dayType) {
            OvertimeDayType::Workday => [[1, 1.5], [INF, 2.0]],
            default => $workdaysPerWeek >= 6
                ? [[7, 2.0], [1, 3.0], [INF, 4.0]]
                : [[8, 2.0], [1, 3.0], [INF, 4.0]],
        };

        $rows = [];
        foreach ($tiers as [$size, $multiplier]) {
            if ($hours <= 0) {
                break;
            }

            $portion = min($hours, $size);
            $rows[] = ['hours' => round($portion, 2), 'multiplier' => $multiplier];
            $hours -= $portion;
        }

        return $rows;
    }

    /**
     * Jam lembur setelah dikalikan pengali (dasar perhitungan upah lembur).
     */
    public static function weightedHours(int $minutes, OvertimeDayType $dayType, int $workdaysPerWeek = 6): float
    {
        return round(array_sum(array_map(
            fn (array $row): float => $row['hours'] * $row['multiplier'],
            self::breakdown($minutes, $dayType, $workdaysPerWeek),
        )), 2);
    }
}
