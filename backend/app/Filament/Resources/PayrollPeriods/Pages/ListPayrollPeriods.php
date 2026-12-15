<?php

namespace App\Filament\Resources\PayrollPeriods\Pages;

use App\Filament\Resources\PayrollPeriods\PayrollPeriodResource;
use App\Models\PayrollPeriod;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListPayrollPeriods extends ListRecords
{
    protected static string $resource = PayrollPeriodResource::class;

    /**
     * Daftar periode hanya untuk pemegang izin payroll.view; approver cukup membuka periode dari kotak masuk.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function canAccess(array $parameters = []): bool
    {
        return PayrollPeriodResource::canViewAny();
    }

    protected function getHeaderActions(): array
    {
        $months = [];
        foreach (range(1, 12) as $month) {
            $months[$month] = CarbonImmutable::create(2000, $month, 1)->locale('id')->translatedFormat('F');
        }
        $year = (int) now()->year;

        return [
            Action::make('create')
                ->label('Buat periode')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => auth()->user()->can('create', PayrollPeriod::class))
                ->modalWidth('md')
                ->fillForm(fn (): array => ['year' => $year, 'month' => (int) now()->month])
                ->schema([
                    Select::make('month')->label('Bulan')->options($months)->required(),
                    Select::make('year')->label('Tahun')->options(array_combine(range($year - 1, $year + 1), range($year - 1, $year + 1)))->required(),
                ])
                ->action(function (array $data): void {
                    $period = PayrollPeriod::forMonth((int) $data['year'], (int) $data['month']);
                    $this->redirect(PayrollPeriodResource::getUrl('view', ['record' => $period]));
                }),
        ];
    }
}
