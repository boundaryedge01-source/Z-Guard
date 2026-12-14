<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Domain\Audit\AuditedExport;
use App\Exports\AttendancesExport;
use App\Filament\Resources\Attendances\AttendanceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListAttendances extends ListRecords
{
    protected static string $resource = AttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): BinaryFileResponse => AuditedExport::download(
                    new AttendancesExport($this->getFilteredSortedTableQuery()),
                    'absensi-'.now()->format('Ymd-His').'.xlsx',
                    'absensi',
                    $this->getFilteredSortedTableQuery(),
                )),
        ];
    }
}
