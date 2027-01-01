<?php

namespace App\Filament\Resources\ExpenditureCategories;

use App\Enums\AccountType;
use App\Enums\ExpenditureKind;
use App\Enums\Module;
use App\Filament\Resources\ExpenditureCategories\Pages\ManageExpenditureCategories;
use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\ExpenditureCategory;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ExpenditureCategoryResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Assets->enabled() && parent::canAccess();
    }

    protected static ?string $model = ExpenditureCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = 'Aset';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'expenditure-categories';

    protected static ?string $modelLabel = 'kategori pengeluaran';

    protected static ?string $pluralModelLabel = 'Kategori Pengeluaran';

    public static function form(Schema $schema): Schema
    {
        $isCapex = fn (Get $get): bool => $get('kind') === ExpenditureKind::Capex->value || $get('kind') === ExpenditureKind::Capex;

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nama')->required()->maxLength(255),
                Select::make('kind')->label('Jenis')->options(ExpenditureKind::options())->required()->live(),
                Select::make('account_id')->label('Akun beban')
                    ->options(fn (): array => Account::postableOptions(AccountType::Expense))
                    ->searchable()
                    ->visible(fn (Get $get): bool => ! $isCapex($get))
                    ->required(fn (Get $get): bool => ! $isCapex($get)),
                Select::make('asset_category_id')->label('Kategori aset')
                    ->options(fn (): array => AssetCategory::query()->where('is_active', true)->pluck('name', 'id')->all())
                    ->visible($isCapex)
                    ->required($isCapex),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('kind')->label('Jenis')->badge(),
                TextColumn::make('posting')->label('Dibukukan ke')
                    ->state(fn (ExpenditureCategory $record): string => $record->assetCategory?->name ?? $record->account?->label() ?? '-'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->defaultSort('kind')
            ->filters([SelectFilter::make('kind')->label('Jenis')->options(ExpenditureKind::options())])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExpenditureCategories::route('/'),
        ];
    }
}
