<?php

namespace App\Filament\Resources\LeaveRequests\Pages;

use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Support\Pages\ListRequests;

class ListLeaveRequests extends ListRequests
{
    protected static string $resource = LeaveRequestResource::class;
}
