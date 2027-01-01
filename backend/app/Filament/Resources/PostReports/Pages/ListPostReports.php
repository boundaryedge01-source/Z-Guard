<?php

namespace App\Filament\Resources\PostReports\Pages;

use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use App\Filament\Resources\PostReports\PostReportResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPostReports extends ListRecords
{
    protected static string $resource = PostReportResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Perlu ditangani')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', PostReportStatus::Closed->value)),
            'findings' => Tab::make('Temuan')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('kind', PostReportKind::Finding->value)),
            'info' => Tab::make('Informasi')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('kind', PostReportKind::Info->value)),
            'all' => Tab::make('Semua'),
        ];
    }
}
