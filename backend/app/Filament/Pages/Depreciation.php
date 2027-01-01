<?php

namespace App\Filament\Pages;

use App\Domain\Assets\DepreciationService;
use App\Domain\Ledger\LedgerException;
use App\Enums\Module;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\Journal;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Riwayat jurnal penyusutan bulanan dan tombol jalankan manual (otomatis tiap tanggal 1 untuk bulan sebelumnya).
 */
class Depreciation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingDown;

    protected static string|UnitEnum|null $navigationGroup = 'Aset';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Penyusutan';

    protected static ?string $title = 'Penyusutan Aset';

    protected static ?string $slug = 'depreciation';

    protected ?string $subheading = 'Dijalankan otomatis tiap tanggal 1 untuk bulan sebelumnya. Penyusutan dimulai pada bulan aset diterima.';

    public static function canAccess(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Assets->enabled()) {
            return false;
        }

        /** @var User|null $user */
        $user = auth()->user();

        return (bool) $user?->is_active && ($user->can('assets.view') || $user->can('finance.view'));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Journal::query()->where('source_type', Journal::SOURCE_DEPRECIATION)->with('lines'))
            ->columns([
                TextColumn::make('date')->label('Bulan')->date('F Y'),
                TextColumn::make('number')->label('Jurnal')->fontFamily('mono'),
                TextColumn::make('total')->label('Total penyusutan')->alignEnd()->state(fn (Journal $record): string => Money::format($record->totalDebit())),
                TextColumn::make('state')->label('Status')->badge(),
            ])
            ->defaultSort('date', 'desc')
            ->recordUrl(fn (Journal $record): ?string => JournalResource::canView($record) ? JournalResource::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading('Belum ada penyusutan');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')
                ->label('Jalankan penyusutan')
                ->icon(Heroicon::OutlinedPlay)
                ->visible(fn (): bool => FiscalPeriodResource::user()->can('finance.manage'))
                ->schema([
                    TextInput::make('period')->label('Bulan (TTTT-BB)')->default(now()->subMonthNoOverflow()->format('Y-m'))->required()->regex('/^\d{4}-\d{2}$/'),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        $journal = app(DepreciationService::class)->run($data['period'], FiscalPeriodResource::user());
                    } catch (LedgerException $exception) {
                        Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->send();
                        $action->halt();

                        return;
                    }

                    $journal === null
                        ? Notification::make()->title('Tidak ada aset yang perlu disusutkan untuk '.$data['period'])->warning()->send()
                        : Notification::make()->title('Penyusutan '.$data['period'].' diposting ('.$journal->number.')')->success()->send();
                }),
        ];
    }
}
