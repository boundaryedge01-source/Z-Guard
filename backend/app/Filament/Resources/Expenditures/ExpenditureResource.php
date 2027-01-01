<?php

namespace App\Filament\Resources\Expenditures;

use App\Enums\ExpenditureKind;
use App\Enums\Module;
use App\Enums\RequestType;
use App\Filament\Resources\Expenditures\Pages\CreateExpenditure;
use App\Filament\Resources\Expenditures\Pages\EditExpenditure;
use App\Filament\Resources\Expenditures\Pages\ListExpenditures;
use App\Filament\Resources\Expenditures\Pages\ViewExpenditure;
use App\Filament\Resources\Expenditures\Schemas\ExpenditureForm;
use App\Filament\Resources\Expenditures\Schemas\ExpenditureInfolist;
use App\Filament\Support\BaseRequestResource;
use App\Filament\Support\RequestTable;
use App\Models\Expenditure;
use App\Support\Money;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class ExpenditureResource extends BaseRequestResource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Assets->enabled() && parent::canAccess();
    }

    protected static ?string $model = Expenditure::class;

    protected static string|UnitEnum|null $navigationGroup = 'Aset';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'expenditures';

    protected static ?string $modelLabel = 'pengajuan pengeluaran';

    protected static ?string $pluralModelLabel = 'Pengajuan Pengeluaran';

    public static function requestType(): RequestType
    {
        return RequestType::Expenditure;
    }

    public static function form(Schema $schema): Schema
    {
        return ExpenditureForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ExpenditureInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('kind')->label('Jenis')->badge()->color(fn (ExpenditureKind $state): string => $state === ExpenditureKind::Capex ? 'info' : 'gray'),
            TextColumn::make('category.name')->label('Kategori')->wrap(),
            TextColumn::make('amount')->label('Nominal')->alignEnd()->formatStateUsing(fn (int $state): string => Money::format($state)),
            TextColumn::make('journal_id')
                ->label('Realisasi')
                ->badge()
                ->state(fn (Expenditure $record): ?string => $record->isRealized() ? 'Sudah' : ($record->status->value === 'approved' ? 'Belum' : null))
                ->color(fn (?string $state): string => $state === 'Sudah' ? 'success' : 'warning')
                ->placeholder('-'),
        ], [
            SelectFilter::make('kind')->label('Jenis')->options(ExpenditureKind::options()),
            TernaryFilter::make('realized')
                ->label('Realisasi')
                ->trueLabel('Sudah direalisasi')
                ->falseLabel('Disetujui, belum direalisasi')
                ->queries(
                    true: fn ($query) => $query->whereNotNull('journal_id'),
                    false: fn ($query) => $query->whereNull('journal_id')->where('status', 'approved'),
                ),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenditures::route('/'),
            'create' => CreateExpenditure::route('/create'),
            'view' => ViewExpenditure::route('/{record}'),
            'edit' => EditExpenditure::route('/{record}/edit'),
        ];
    }
}
