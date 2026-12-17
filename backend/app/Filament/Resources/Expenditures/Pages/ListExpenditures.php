<?php

namespace App\Filament\Resources\Expenditures\Pages;

use App\Filament\Resources\Expenditures\ExpenditureResource;
use App\Filament\Support\Pages\ListRequests;

class ListExpenditures extends ListRequests
{
    protected static string $resource = ExpenditureResource::class;
}
