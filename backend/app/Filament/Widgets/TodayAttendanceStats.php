<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Attendance;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TodayAttendanceStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Absensi hari ini';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Attendance::class) ?? false;
    }

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $today = now()->toDateString();
        $activeEmployees = EmployeeResource::getEloquentQuery()->where('is_active', true)->count();

        $todayCounts = AttendanceResource::getEloquentQuery()
            ->whereDate('work_date', $today)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $onTime = (int) ($todayCounts[AttendanceStatus::Hadir->value] ?? 0);
        $late = (int) ($todayCounts[AttendanceStatus::Terlambat->value] ?? 0);
        $leave = (int) ($todayCounts[AttendanceStatus::Izin->value] ?? 0)
            + (int) ($todayCounts[AttendanceStatus::Sakit->value] ?? 0)
            + (int) ($todayCounts[AttendanceStatus::Cuti->value] ?? 0);
        $present = $onTime + $late;
        $notYet = max(0, $activeEmployees - $todayCounts->sum());

        $percentage = $activeEmployees > 0 ? round($present / $activeEmployees * 100) : 0;

        return [
            Stat::make('Pegawai aktif', number_format($activeEmployees, 0, ',', '.'))
                ->icon(Heroicon::OutlinedUsers),
            Stat::make('Hadir', number_format($present, 0, ',', '.'))
                ->description("{$percentage}% dari pegawai aktif")
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success'),
            Stat::make('Terlambat', number_format($late, 0, ',', '.'))
                ->description($present > 0 ? round($late / $present * 100).'% dari yang hadir' : 'Belum ada yang absen')
                ->icon(Heroicon::OutlinedClock)
                ->color($late > 0 ? 'danger' : 'gray'),
            Stat::make('Izin / Sakit / Cuti', number_format($leave, 0, ',', '.'))
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info'),
            Stat::make('Belum absen', number_format($notYet, 0, ',', '.'))
                ->description('Termasuk yang libur / belum masuk shift')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($notYet > 0 ? 'warning' : 'gray'),
        ];
    }

    protected function getColumns(): int
    {
        return 5;
    }
}
