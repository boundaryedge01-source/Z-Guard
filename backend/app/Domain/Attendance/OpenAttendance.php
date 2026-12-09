<?php

namespace App\Domain\Attendance;

use App\Models\Attendance;
use App\Models\Employee;
use Carbon\CarbonImmutable;

class OpenAttendance
{
    /**
     * Absensi terakhir yang sudah absen masuk tapi belum absen pulang dan masih dalam batas waktu.
     */
    public static function for(Employee $employee, CarbonImmutable $now): ?Attendance
    {
        return Attendance::query()
            ->with(['area', 'shift'])
            ->where('employee_id', $employee->id)
            ->whereNotNull('check_in_at')
            ->whereNull('check_out_at')
            ->where('scheduled_end', '>=', $now->subHours(CheckOutAction::graceHours()))
            ->latest('check_in_at')
            ->first();
    }
}
