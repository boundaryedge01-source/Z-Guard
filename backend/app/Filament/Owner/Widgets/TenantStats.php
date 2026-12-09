<?php

namespace App\Filament\Owner\Widgets;

use App\Models\Tenant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TenantStats extends StatsOverviewWidget
{
    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $tenants = Tenant::query()->get();
        $expiringSoon = $tenants->filter(fn (Tenant $tenant): bool => $tenant->is_active
            && $tenant->subscription_ends_at !== null
            && $tenant->subscription_ends_at->between(today(), today()->addDays(30)));

        return [
            Stat::make('Perusahaan penyewa', $tenants->count()),
            Stat::make('Aktif', $tenants->filter(fn (Tenant $tenant): bool => $tenant->isAccessible())->count())
                ->color('success'),
            Stat::make('Sewa habis ≤ 30 hari', $expiringSoon->count())
                ->color($expiringSoon->isEmpty() ? 'gray' : 'warning'),
        ];
    }
}
