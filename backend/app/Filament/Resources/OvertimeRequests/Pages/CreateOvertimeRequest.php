<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Domain\Overtime\OvertimeRequestService;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateOvertimeRequest extends CreateRequest
{
    protected static string $resource = OvertimeRequestResource::class;

    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(OvertimeRequestService::class)->create($employee, $data, $attachment, $user);
    }
}
