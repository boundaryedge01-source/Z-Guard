<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Department;
use App\Models\Employee;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EmployeesPerDepartment extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Pegawai per departemen';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Employee::class) ?? false;
    }

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $counts = EmployeeResource::getEloquentQuery()
            ->where('is_active', true)
            ->toBase()
            ->selectRaw('department_id, employment_status, count(*) as total')
            ->groupBy('department_id', 'employment_status')
            ->get()
            ->groupBy('department_id');

        return Department::query()
            ->orderBy('code')
            ->get()
            ->map(function (Department $department) use ($counts): Stat {
                $rows = $counts->get($department->id, collect());
                $byStatus = $rows->mapWithKeys(fn ($row): array => [(string) $row->employment_status => (int) $row->total]);

                return Stat::make($department->name, number_format($rows->sum('total'), 0, ',', '.'))
                    ->description(sprintf('Tetap %d · Kontrak %d', $byStatus['tetap'] ?? 0, $byStatus['kontrak'] ?? 0))
                    ->url(EmployeeResource::getUrl('index', ['filters' => ['department_id' => ['value' => $department->id]]]));
            })
            ->values()
            ->all();
    }
}
