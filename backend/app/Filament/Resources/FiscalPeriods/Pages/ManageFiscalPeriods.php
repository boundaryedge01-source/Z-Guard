<?php

namespace App\Filament\Resources\FiscalPeriods\Pages;

use App\Domain\Ledger\LedgerService;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Models\User;
use Database\Seeders\LedgerDefaultsSeeder;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageFiscalPeriods extends ManageRecords
{
    protected static string $resource = FiscalPeriodResource::class;

    protected ?string $subheading = 'Tahun buku = tahun kalender. Tutup bulan setelah semua jurnal (gaji, penyusutan, jurnal manual) selesai.';

    protected function getHeaderActions(): array
    {
        $year = fn (): TextInput => TextInput::make('year')->label('Tahun')->integer()->minValue(2020)->maxValue(2100)->default((int) now()->year)->required();

        return [
            Action::make('generate')
                ->label('Siapkan 12 periode')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => FiscalPeriodResource::user()->can('finance.manage'))
                ->schema([$year()])
                ->action(function (array $data): void {
                    (new LedgerDefaultsSeeder)->seedFiscalPeriods((int) $data['year']);
                    Notification::make()->title('Periode buku '.$data['year'].' siap')->success()->send();
                }),
            Action::make('close_year')
                ->label('Tutup tahun')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('gray')
                ->visible(fn (): bool => FiscalPeriodResource::user()->hasRole(User::ROLE_SUPERADMIN))
                ->modalDescription('Saldo pendapatan dan beban tahun ini dipindah ke Laba Ditahan dengan jurnal penutup per 31 Desember.')
                ->schema([$year()->default((int) now()->subYear()->year)])
                ->action(fn (array $data, Action $action) => FiscalPeriodResource::attempt(
                    $action,
                    fn () => app(LedgerService::class)->closeYear((int) $data['year'], FiscalPeriodResource::user()),
                    'Jurnal tutup tahun diposting',
                )),
        ];
    }
}
