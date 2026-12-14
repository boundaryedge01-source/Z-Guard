<?php

namespace App\Filament\Resources\AttendanceCorrections\Pages;

use App\Domain\Requests\AttendanceCorrectionService;
use App\Filament\Resources\AttendanceCorrections\AttendanceCorrectionResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateAttendanceCorrection extends CreateRequest
{
    protected static string $resource = AttendanceCorrectionResource::class;

    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(AttendanceCorrectionService::class)->create($employee, $data, $attachment, $user);
    }
}
