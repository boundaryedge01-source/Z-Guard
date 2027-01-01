<?php

namespace App\Filament\Resources\OpeningBalances;

use App\Enums\Module;
use App\Filament\Resources\OpeningBalances\Pages\ManageOpeningBalances;
use App\Filament\Support\MoneyColumn;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Journal;
use App\Models\OpeningBalance;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class OpeningBalanceResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Finance->enabled() && parent::canAccess();
    }

    protected static ?string $model = OpeningBalance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'opening-balances';

    protected static ?string $modelLabel = 'saldo awal';

    protected static ?string $pluralModelLabel = 'Saldo Awal';

    public static function isPosted(int $year): bool
    {
        return Journal::query()->where('source_key', 'opening:'.$year)->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('year')->label('Tahun')->integer()->default((int) now()->year)->required()->minValue(2020)->maxValue(2100),
                Select::make('account_id')->label('Akun')->options(fn (): array => Account::postableOptions())->searchable()->required(),
                Select::make('cost_center_id')->label('Pusat biaya')->options(fn (): array => CostCenter::options())->searchable(),
                TextInput::make('debit')->label('Debit')->integer()->minValue(0)->default(0)->prefix('Rp'),
                TextInput::make('credit')->label('Kredit')->integer()->minValue(0)->default(0)->prefix('Rp'),
            ]);
    }

    public static function table(Table $table): Table
    {
        $editable = fn (OpeningBalance $record): bool => ! self::isPosted($record->year) && static::canCreate();

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('account', 'costCenter'))
            ->columns([
                TextColumn::make('year')->label('Tahun')->sortable(),
                TextColumn::make('account.code')->label('Kode')->fontFamily('mono'),
                TextColumn::make('account.name')->label('Akun')->searchable(),
                TextColumn::make('costCenter.name')->label('Pusat biaya')->placeholder('-'),
                MoneyColumn::make('debit', 'Debit'),
                MoneyColumn::make('credit', 'Kredit'),
            ])
            ->defaultSort('account_id')
            ->paginated(false)
            ->filters([
                SelectFilter::make('year')->label('Tahun')
                    ->options(fn (): array => OpeningBalance::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
            ])
            ->recordActions([
                EditAction::make()->visible($editable),
                DeleteAction::make()->visible($editable),
            ])
            ->emptyStateHeading('Belum ada saldo awal')
            ->emptyStateDescription('Isi saldo setiap akun per 1 Januari tahun mulai memakai pembukuan (dari neraca akhir tahun sebelumnya). Total debit harus sama dengan total kredit.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOpeningBalances::route('/'),
        ];
    }
}
