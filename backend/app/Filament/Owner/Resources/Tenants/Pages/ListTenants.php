<?php

namespace App\Filament\Owner\Resources\Tenants\Pages;

use App\Filament\Owner\Resources\Tenants\TenantResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTenants extends ListRecords
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Daftarkan perusahaan'),
        ];
    }
}
