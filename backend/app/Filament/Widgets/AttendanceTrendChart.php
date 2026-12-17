<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use Carbon\CarbonPeriod;
use Filament\Widgets\ChartWidget;

class AttendanceTrendChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Tepat waktu dan terlambat, 30 hari terakhir';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $from = now()->subDays(29)->startOfDay();
        $until = now()->startOfDay();

        $rows = AttendanceResource::getEloquentQuery()
            ->whereDate('work_date', '>=', $from->toDateString())
            ->whereDate('work_date', '<=', $until->toDateString())
            ->whereIn('status', [AttendanceStatus::Hadir->value, AttendanceStatus::Terlambat->value])
            ->toBase()
            ->selectRaw('date(work_date) as day, status, count(*) as total')
            ->groupByRaw('date(work_date), status')
            ->get()
            ->groupBy(fn ($row): string => substr((string) $row->day, 0, 10));

        $labels = [];
        $onTime = [];
        $late = [];

        foreach (CarbonPeriod::create($from, $until) as $date) {
            $day = $rows->get($date->toDateString(), collect());
            $labels[] = $date->format('d/m');
            $onTime[] = (int) $day->firstWhere('status', AttendanceStatus::Hadir->value)?->total;
            $late[] = (int) $day->firstWhere('status', AttendanceStatus::Terlambat->value)?->total;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Tepat waktu',
                    'data' => $onTime,
                    'backgroundColor' => '#1F3A5F',
                    'stack' => 'hadir',
                ],
                [
                    'label' => 'Terlambat',
                    'data' => $late,
                    'backgroundColor' => '#B91C1C',
                    'stack' => 'hadir',
                ],
            ],
            'labels' => $labels,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['stacked' => true, 'grid' => ['display' => false]],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
            'plugins' => ['legend' => ['position' => 'bottom']],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
