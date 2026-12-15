<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Domain\Payroll\LoanService;
use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateLoan extends CreateRequest
{
    protected static string $resource = LoanResource::class;

    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(LoanService::class)->create($employee, $data, $attachment, $user);
    }
}
