<?php

namespace App\Domain\Attendance;

use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Collection;

class AvailableShifts
{
    /**
     * Shift yang boleh dipilih pegawai: shift milik areanya, atau semua shift aktif bila area belum diatur.
     *
     * @return Collection<int, Shift>
     */
    public static function for(Employee $employee): Collection
    {
        $areaShifts = $employee->area?->shifts()->where('is_active', true)->orderBy('start_time')->get();

        if ($areaShifts !== null && $areaShifts->isNotEmpty()) {
            return $areaShifts;
        }

        return Shift::query()->where('is_active', true)->orderBy('start_time')->get();
    }
}
