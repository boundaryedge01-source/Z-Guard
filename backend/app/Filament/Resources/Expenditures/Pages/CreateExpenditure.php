<?php

namespace App\Filament\Resources\Expenditures\Pages;

use App\Domain\Assets\ExpenditureService;
use App\Filament\Resources\Expenditures\ExpenditureResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateExpenditure extends CreateRequest
{
    protected static string $resource = ExpenditureResource::class;

    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(ExpenditureService::class)->create($employee, $data, $attachment, $user);
    }
}
