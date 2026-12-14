<?php

namespace App\Filament\Resources\LeaveRequests\Pages;

use App\Domain\Leave\LeaveRequestService;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateLeaveRequest extends CreateRequest
{
    protected static string $resource = LeaveRequestResource::class;

    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(LeaveRequestService::class)->create($employee, $data, $attachment, $user);
    }
}
