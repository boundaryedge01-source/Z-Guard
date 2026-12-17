<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\JournalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJournals extends ListRecords
{
    protected static string $resource = JournalResource::class;

    /**
     * Daftar jurnal hanya untuk pemegang izin finance.view; approver cukup membuka jurnal dari kotak masuk.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function canAccess(array $parameters = []): bool
    {
        return JournalResource::canViewAny();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Buat jurnal manual'),
        ];
    }
}
