<?php

namespace App\Filament\Widgets;

use App\Domain\Approvals\ApprovalService;
use App\Enums\RequestStatus;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Resources\AttendanceCorrections\AttendanceCorrectionResource;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Resources\Resignations\ResignationResource;
use App\Filament\Resources\SupplyRequests\SupplyRequestResource;
use App\Models\LeaveRequest;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan pengajuan di dashboard: yang menunggu keputusan Anda, total yang masih berjalan, dan yang sedang izin hari ini.
 */
class RequestStats extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Pengajuan';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', LeaveRequest::class) ?? false;
    }

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $today = now()->toDateString();

        $waitingOnMe = app(ApprovalService::class)->pendingFor($user)->count();

        $pendingPerType = collect([
            'Izin/cuti' => LeaveRequestResource::class,
            'Lembur' => OvertimeRequestResource::class,
            'Koreksi' => AttendanceCorrectionResource::class,
            'Resign' => ResignationResource::class,
            'Barang' => SupplyRequestResource::class,
        ])->filter(fn (string $resource): bool => $resource::requestType()->isEnabled())->map(fn (string $resource): int => $resource::getEloquentQuery()->where('status', RequestStatus::Pending->value)->count());

        $onLeaveToday = LeaveRequestResource::getEloquentQuery()
            ->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->distinct()
            ->count('employee_id');

        return [
            Stat::make('Menunggu keputusan Anda', number_format($waitingOnMe, 0, ',', '.'))
                ->description($waitingOnMe > 0 ? 'Buka kotak approval' : 'Tidak ada yang menunggu')
                ->icon(Heroicon::OutlinedInboxStack)
                ->color($waitingOnMe > 0 ? 'warning' : 'gray')
                ->url(ApprovalInbox::getUrl()),
            Stat::make('Pengajuan berjalan', number_format($pendingPerType->sum(), 0, ',', '.'))
                ->description($pendingPerType->filter()->map(fn (int $count, string $label): string => "{$label} {$count}")->implode(' · ') ?: 'Semua sudah diputuskan')
                ->icon(Heroicon::OutlinedDocumentText),
            Stat::make('Sedang izin/cuti hari ini', number_format($onLeaveToday, 0, ',', '.'))
                ->description('Pengajuan yang sudah disetujui')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->url(LeaveRequestResource::getUrl('index')),
        ];
    }

    protected function getColumns(): int
    {
        return 3;
    }
}
