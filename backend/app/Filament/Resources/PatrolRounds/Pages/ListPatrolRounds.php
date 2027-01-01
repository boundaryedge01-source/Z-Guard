<?php

namespace App\Filament\Resources\PatrolRounds\Pages;

use App\Domain\Audit\AuditedExport;
use App\Domain\Patrol\PatrolPlanner;
use App\Exports\PatrolRoundsExport;
use App\Filament\Resources\PatrolRounds\PatrolRoundResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListPatrolRounds extends ListRecords
{
    protected static string $resource = PatrolRoundResource::class;

    /**
     * Perbarui status ronde yang jamnya sudah lewat sebelum tabel dibaca.
     */
    public function mount(): void
    {
        app(PatrolPlanner::class)->closeExpired();

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): BinaryFileResponse => AuditedExport::download(
                    new PatrolRoundsExport($this->getFilteredSortedTableQuery()),
                    'patroli-'.now()->format('Ymd-His').'.xlsx',
                    'patroli',
                    $this->getFilteredSortedTableQuery(),
                )),
        ];
    }
}
