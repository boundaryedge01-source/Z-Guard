<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Exports\AttendancesExport;
use App\Filament\Resources\Attendances\AttendanceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Maatwebsite\Excel\Facades\Excel;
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
                ->action(fn (): BinaryFileResponse => Excel::download(
                    new AttendancesExport($this->getFilteredSortedTableQuery()),
                    'absensi-'.now()->format('Ymd-His').'.xlsx',
                )),
        ];
    }
}
