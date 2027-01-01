<?php

namespace App\Filament\Widgets;

use App\Domain\Patrol\PatrolPlanner;
use App\Enums\PatrolRoundStatus;
use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use App\Enums\RequestStatus;
use App\Filament\Resources\PatrolRounds\PatrolRoundResource;
use App\Filament\Resources\PostReports\PostReportResource;
use App\Filament\Resources\SupplyRequests\SupplyRequestResource;
use App\Models\PatrolRound;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PatrolTodayStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Patroli dan laporan pos';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', PatrolRound::class) ?? false;
    }

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        app(PatrolPlanner::class)->closeExpired();

        $counts = PatrolRoundResource::getEloquentQuery()
            ->whereDate('work_date', now()->toDateString())
            ->toBase()
            ->select('status')
            ->selectRaw('count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $done = (int) ($counts[PatrolRoundStatus::Done->value] ?? 0);
        $missed = (int) ($counts[PatrolRoundStatus::Missed->value] ?? 0) + (int) ($counts[PatrolRoundStatus::Partial->value] ?? 0);
        $upcoming = (int) ($counts[PatrolRoundStatus::Waiting->value] ?? 0) + (int) ($counts[PatrolRoundStatus::Running->value] ?? 0);
        $total = $done + $missed + $upcoming;

        $openFindings = PostReportResource::getEloquentQuery()
            ->where('kind', PostReportKind::Finding->value)
            ->where('status', '!=', PostReportStatus::Closed->value)
            ->count();

        $toShip = SupplyRequestResource::getEloquentQuery()
            ->where('status', RequestStatus::Approved->value)
            ->whereNull('shipped_at')
            ->count();
        $waitingApproval = SupplyRequestResource::getEloquentQuery()
            ->where('status', RequestStatus::Pending->value)
            ->count();

        return [
            Stat::make('Ronde selesai hari ini', $total > 0 ? "{$done} dari {$total}" : '0')
                ->description($total > 0 ? "{$upcoming} ronde belum lewat waktunya" : 'Belum ada petugas yang absen di area berpatroli')
                ->icon(Heroicon::OutlinedMapPin)
                ->url(PatrolRoundResource::getUrl('index')),
            Stat::make('Terlewat atau tidak lengkap', number_format($missed, 0, ',', '.'))
                ->description($missed > 0 ? 'Cek riwayat patroli hari ini' : 'Semua ronde yang lewat sudah lengkap')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($missed > 0 ? 'danger' : 'gray')
                ->url(PatrolRoundResource::getUrl('index', ['tableFilters' => ['status' => ['values' => [PatrolRoundStatus::Missed->value, PatrolRoundStatus::Partial->value]]]])),
            Stat::make('Temuan belum selesai', number_format($openFindings, 0, ',', '.'))
                ->description($openFindings > 0 ? 'Perlu perintah atau ditutup' : 'Tidak ada temuan terbuka')
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->color($openFindings > 0 ? 'danger' : 'gray')
                ->url(PostReportResource::getUrl('index')),
            Stat::make('Barang perlu dikirim', number_format($toShip, 0, ',', '.'))
                ->description("{$waitingApproval} permintaan menunggu persetujuan")
                ->icon(Heroicon::OutlinedCube)
                ->color($toShip > 0 ? 'warning' : 'gray')
                ->url(SupplyRequestResource::getUrl('index')),
        ];
    }

    protected function getColumns(): int
    {
        return 4;
    }
}
