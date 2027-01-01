<?php

namespace App\Filament\Resources\SupplyRequests\Pages;

use App\Domain\Reports\SupplyRequestService;
use App\Filament\Resources\SupplyRequests\SupplyRequestResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateSupplyRequest extends CreateRequest
{
    protected static string $resource = SupplyRequestResource::class;

    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(SupplyRequestService::class)->create($employee, $data, $attachment, $user);
    }
}
