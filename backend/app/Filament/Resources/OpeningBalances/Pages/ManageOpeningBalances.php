<?php

namespace App\Filament\Resources\OpeningBalances\Pages;

use App\Domain\Ledger\LedgerService;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Filament\Resources\OpeningBalances\OpeningBalanceResource;
use App\Models\OpeningBalance;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageOpeningBalances extends ManageRecords
{
    protected static string $resource = OpeningBalanceResource::class;

    public function getSubheading(): ?string
    {
        $year = (int) ($this->tableFilters['year']['value'] ?? now()->year);
        $rows = OpeningBalance::query()->where('year', $year)->get(['debit', 'credit']);
        if ($rows->isEmpty()) {
            return "Saldo awal {$year} belum diisi.";
        }

        $debit = (int) $rows->sum('debit');
        $credit = (int) $rows->sum('credit');

        return sprintf('Tahun %d: total debit %s, total kredit %s%s', $year, Money::format($debit), Money::format($credit),
            OpeningBalanceResource::isPosted($year) ? ' (sudah diposting).' : ($debit === $credit ? ' (seimbang, siap diposting).' : ', selisih '.Money::format(abs($debit - $credit)).'.'));
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah saldo akun'),
            Action::make('post')
                ->label('Posting saldo awal')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible(fn (): bool => OpeningBalanceResource::canCreate())
                ->modalDescription('Saldo awal diposting sebagai jurnal tanggal 1 Januari dan tidak bisa diubah lagi (koreksi lewat jurnal manual).')
                ->schema([TextInput::make('year')->label('Tahun')->integer()->default((int) now()->year)->required()])
                ->action(fn (array $data, Action $action) => FiscalPeriodResource::attempt(
                    $action,
                    fn () => app(LedgerService::class)->postOpeningBalances((int) $data['year'], FiscalPeriodResource::user()),
                    'Saldo awal diposting',
                )),
        ];
    }
}
