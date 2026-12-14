<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Support\Pages\ListRequests;

class ListOvertimeRequests extends ListRequests
{
    protected static string $resource = OvertimeRequestResource::class;
}
