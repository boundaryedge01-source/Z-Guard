<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Domain\Ledger\LedgerService;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\RequestActions;
use App\Models\Journal;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @property Journal $record
 */
class ViewJournal extends ViewRecord
{
    protected static string $resource = JournalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RequestActions::approve(),
            RequestActions::reject(),
            Action::make('void')
                ->label('Batalkan (jurnal balik)')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->visible(fn (): bool => $this->record->isPosted()
                    && $this->record->source_type !== Journal::SOURCE_REVERSAL
                    && FiscalPeriodResource::user()->can('finance.manage'))
                ->modalDescription('Jurnal tidak dihapus; dibuat jurnal balik dengan nominal berlawanan. Transaksi sumbernya bisa dijurnal ulang setelah ini.')
                ->schema([Textarea::make('reason')->label('Alasan pembatalan')->required()->maxLength(500)])
                ->action(function (array $data, Action $action): void {
                    FiscalPeriodResource::attempt($action, fn () => app(LedgerService::class)->void($this->record, $data['reason'], FiscalPeriodResource::user()), 'Jurnal dibatalkan dengan jurnal balik');
                    $this->record->refresh();
                }),
        ];
    }
}
