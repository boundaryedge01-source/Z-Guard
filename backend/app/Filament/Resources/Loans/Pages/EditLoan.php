<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Domain\Payroll\LoanService;
use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\Loan;
use Illuminate\Database\Eloquent\Model;

class EditLoan extends EditRequest
{
    protected static string $resource = LoanResource::class;

    /**
     * @param  Loan  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(LoanService::class)->update($record, $data, $attachment);
    }
}
