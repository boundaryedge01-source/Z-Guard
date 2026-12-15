<?php

namespace App\Filament\Resources\PayrollRateSets\Pages;

use App\Filament\Resources\PayrollRateSets\PayrollRateSetResource;
use App\Models\PayrollRateSet;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollRateSets extends ManageRecords
{
    protected static string $resource = PayrollRateSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tarif baru')
                ->fillForm(fn (): array => [
                    'effective_from' => now()->startOfYear()->addYear()->toDateString(),
                    'rates' => PayrollRateSet::ratesFor(now()),
                ]),
        ];
    }
}
