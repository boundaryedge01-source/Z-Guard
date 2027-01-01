<?php

namespace App\Filament\Resources\AssetCategories;

use App\Enums\AccountType;
use App\Enums\DepreciationMethod;
use App\Enums\Module;
use App\Filament\Resources\AssetCategories\Pages\ManageAssetCategories;
use App\Models\Account;
use App\Models\AssetCategory;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AssetCategoryResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Assets->enabled() && parent::canAccess();
    }

    protected static ?string $model = AssetCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Aset';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'asset-categories';

    protected static ?string $modelLabel = 'kategori aset';

    protected static ?string $pluralModelLabel = 'Kategori Aset';

    public static function form(Schema $schema): Schema
    {
        $accounts = fn (): array => Account::postableOptions(AccountType::Asset);

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nama')->required()->maxLength(255),
                TextInput::make('tax_group')->label('Kelompok pajak')->maxLength(30)->helperText('Acuan PMK 72/2023, mis. Kelompok 1 (4 tahun).'),
                Select::make('method')->label('Metode penyusutan')->options(DepreciationMethod::options())->required(),
                TextInput::make('useful_life_months')->label('Masa manfaat')->integer()->minValue(0)->suffix('bulan')->required(),
                Select::make('asset_account_id')->label('Akun aset')->options($accounts)->searchable()->required(),
                Select::make('accumulated_account_id')->label('Akun akumulasi penyusutan')->options($accounts)->searchable()->required(),
                Select::make('expense_account_id')->label('Akun beban penyusutan')->options(fn (): array => Account::postableOptions(AccountType::Expense))->searchable()->required(),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('tax_group')->label('Kelompok')->placeholder('-'),
                TextColumn::make('method')->label('Metode'),
                TextColumn::make('useful_life_months')->label('Masa manfaat')->suffix(' bln'),
                TextColumn::make('assetAccount.name')->label('Akun aset'),
                TextColumn::make('assets_count')->label('Aset')->counts('assets'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAssetCategories::route('/'),
        ];
    }
}
