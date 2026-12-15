<?php

namespace App\Domain\Payroll;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Hitungan hari kerja: 6 hari kerja = Senin–Sabtu, 5 hari kerja = Senin–Jumat; libur resmi pada hari kerja tidak dihitung.
 */
class WorkCalendar
{
    /**
     * @param  list<string>  $holidays  tanggal libur resmi (Y-m-d)
     */
    public static function workingDays(CarbonInterface $from, CarbonInterface $to, int $workdaysPerWeek, array $holidays = []): int
    {
        if ($to->lessThan($from)) {
            return 0;
        }

        $holidays = array_flip($holidays);
        $days = 0;
        for ($date = CarbonImmutable::parse($from->toDateString()); $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            if (self::isWorkday($date, $workdaysPerWeek) && ! isset($holidays[$date->toDateString()])) {
                $days++;
            }
        }

        return $days;
    }

    public static function isWorkday(CarbonInterface $date, int $workdaysPerWeek): bool
    {
        return ! ($date->isSunday() || ($workdaysPerWeek <= 5 && $date->isSaturday()));
    }
}
