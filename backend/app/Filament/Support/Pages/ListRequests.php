<?php

namespace App\Filament\Support\Pages;

use App\Filament\Support\RequestTable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Daftar pengajuan dengan tombol buat atas nama pegawai dan export Excel.
 */
abstract class ListRequests extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [
            RequestTable::exportAction(fn () => $this->getFilteredSortedTableQuery(), static::getResource()::requestType()->slug()),
            CreateAction::make()->label('Buat atas nama pegawai'),
        ];
    }
}
