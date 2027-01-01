<?php

namespace App\Filament\Resources\FiscalPeriods;

use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Enums\FiscalPeriodStatus;
use App\Enums\Module;
use App\Filament\Resources\FiscalPeriods\Pages\ManageFiscalPeriods;
use App\Models\FiscalPeriod;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class FiscalPeriodResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Finance->enabled() && parent::canAccess();
    }

    protected static ?string $model = FiscalPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'fiscal-periods';

    protected static ?string $modelLabel = 'periode buku';

    protected static ?string $pluralModelLabel = 'Periode Buku';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('Periode')->state(fn (FiscalPeriod $record): string => $record->label()),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('journals_count')->label('Jurnal')->counts('journals'),
                TextColumn::make('closed_at')->label('Ditutup')->dateTime('d M Y H:i')->placeholder('-')
                    ->description(fn (FiscalPeriod $record): ?string => $record->closer?->name),
            ])
            ->defaultSort(fn ($query) => $query->orderByDesc('year')->orderByDesc('month'))
            ->filters([
                SelectFilter::make('year')->label('Tahun')
                    ->options(fn (): array => FiscalPeriod::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
            ])
            ->recordActions([
                Action::make('close')
                    ->label('Tutup')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('gray')
                    ->visible(fn (FiscalPeriod $record): bool => $record->isOpen() && self::user()->can('finance.manage'))
                    ->requiresConfirmation()
                    ->modalDescription(fn (FiscalPeriod $record): string => 'Setelah ditutup, tidak ada jurnal baru bertanggal '.$record->label().'.')
                    ->action(fn (FiscalPeriod $record, Action $action) => self::attempt($action, fn () => app(LedgerService::class)->closePeriod($record, self::user()), 'Periode ditutup')),
                Action::make('reopen')
                    ->label('Buka kembali')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->color('warning')
                    ->visible(fn (FiscalPeriod $record): bool => $record->status === FiscalPeriodStatus::Closed && self::user()->hasRole(User::ROLE_SUPERADMIN))
                    ->requiresConfirmation()
                    ->action(fn (FiscalPeriod $record, Action $action) => self::attempt($action, fn () => app(LedgerService::class)->reopenPeriod($record, self::user()), 'Periode dibuka kembali')),
            ]);
    }

    /**
     * @param  Closure(): mixed  $callback
     */
    public static function attempt(Action $action, Closure $callback, string $success): void
    {
        try {
            $callback();
        } catch (LedgerException $exception) {
            Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->persistent()->send();
            $action->halt();

            return;
        }

        Notification::make()->title($success)->success()->send();
    }

    public static function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFiscalPeriods::route('/'),
        ];
    }
}
