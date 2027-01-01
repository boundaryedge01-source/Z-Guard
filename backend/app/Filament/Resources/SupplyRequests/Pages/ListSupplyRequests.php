<?php

namespace App\Filament\Resources\SupplyRequests\Pages;

use App\Filament\Resources\SupplyRequests\SupplyRequestResource;
use App\Filament\Support\Pages\ListRequests;

class ListSupplyRequests extends ListRequests
{
    protected static string $resource = SupplyRequestResource::class;
}
