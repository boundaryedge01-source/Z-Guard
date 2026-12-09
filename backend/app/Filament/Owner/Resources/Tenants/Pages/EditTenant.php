<?php

namespace App\Filament\Owner\Resources\Tenants\Pages;

use App\Filament\Owner\Resources\Tenants\TenantResource;
use Filament\Resources\Pages\EditRecord;

class EditTenant extends EditRecord
{
    protected static string $resource = TenantResource::class;
}
