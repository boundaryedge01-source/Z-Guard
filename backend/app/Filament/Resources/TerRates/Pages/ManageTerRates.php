<?php

namespace App\Filament\Resources\TerRates\Pages;

use App\Filament\Resources\TerRates\TerRateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTerRates extends ManageRecords
{
    protected static string $resource = TerRateResource::class;

    protected ?string $subheading = 'Tarif efektif rata-rata PPh 21 bulanan (PP 58/2023), dipakai untuk Januari–November.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
