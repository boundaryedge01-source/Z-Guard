<?php

namespace App\Exports;

use App\Models\Attendance;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Rekap absensi sesuai filter yang sedang aktif di tabel admin.
 *
 * @implements WithMapping<Attendance>
 */
class AttendancesExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * @param  Builder<Attendance>  $query
     */
    public function __construct(private readonly Builder $query) {}

    /**
     * @return Builder<Attendance>
     */
    public function query(): Builder
    {
        return $this->query->with(['employee.department', 'employee.position', 'shift', 'area.client']);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Tanggal', 'NIP', 'Nama', 'Departemen', 'Jabatan', 'Area', 'Shift', 'Jadwal masuk', 'Jadwal pulang',
            'Jam masuk', 'Jam pulang', 'Status', 'Terlambat (menit)', 'Pulang cepat (menit)',
            'Jarak masuk (m)', 'Jarak pulang (m)', 'Catatan',
        ];
    }

    /**
     * @param  Attendance  $attendance
     * @return list<mixed>
     */
    public function map($attendance): array
    {
        return [
            $attendance->work_date->toDateString(),
            $attendance->employee?->nip,
            $attendance->employee?->name,
            $attendance->employee?->department?->code,
            $attendance->employee?->position?->name,
            $attendance->area?->full_name,
            $attendance->shift?->name,
            $attendance->scheduled_start?->format('H:i'),
            $attendance->scheduled_end?->format('d/m H:i'),
            $attendance->check_in_at?->format('H:i'),
            $attendance->check_out_at?->format('d/m H:i'),
            $attendance->status->label(),
            $attendance->late_minutes,
            $attendance->early_leave_minutes,
            $attendance->check_in_distance_m,
            $attendance->check_out_distance_m,
            $attendance->note,
        ];
    }
}
