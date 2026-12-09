<?php

namespace App\Domain\Attendance;

use App\Models\Setting;
use App\Models\Shift;
use Carbon\CarbonImmutable;

/**
 * Menentukan tanggal kerja sebuah shift untuk waktu absen tertentu.
 */
class ShiftWindow
{
    public function __construct(
        public readonly CarbonImmutable $workDate,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    /**
     * Cari jendela shift yang sedang berlaku: absen masuk dibuka sejak N menit sebelum jam mulai
     * sampai jam selesai shift. Shift lintas hari yang dimulai kemarin juga diperhitungkan.
     */
    public static function resolve(Shift $shift, CarbonImmutable $now): ?self
    {
        $openMinutes = (int) Setting::get('attendance.check_in_open_minutes', 120);

        $candidates = [$now->startOfDay()];
        if ($shift->crossesMidnight()) {
            $candidates[] = $now->subDay()->startOfDay();
        }

        foreach ($candidates as $workDate) {
            [$start, $end] = $shift->scheduleFor($workDate);

            if ($now->greaterThanOrEqualTo($start->subMinutes($openMinutes)) && $now->lessThan($end)) {
                return new self($workDate, $start, $end);
            }
        }

        return null;
    }
}
