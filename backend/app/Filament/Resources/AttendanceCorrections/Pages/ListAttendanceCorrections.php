<?php

namespace App\Filament\Resources\AttendanceCorrections\Pages;

use App\Filament\Resources\AttendanceCorrections\AttendanceCorrectionResource;
use App\Filament\Support\Pages\ListRequests;

class ListAttendanceCorrections extends ListRequests
{
    protected static string $resource = AttendanceCorrectionResource::class;
}
