<?php

namespace App\Filament\Resources\CostCenters;

use App\Enums\CostCenterType;
use App\Enums\Module;
use App\Filament\Resources\CostCenters\Pages\ManageCostCenters;
use App\Models\CostCenter;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class CostCenterResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Finance->enabled() && parent::canAccess();
    }

    protected static ?string $model = CostCenter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'cost-centers';

    protected static ?string $modelLabel = 'pusat biaya';

    protected static ?string $pluralModelLabel = 'Pusat Biaya';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            Toggle::make('is_active')->label('Aktif'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->defaultSort('code')
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(CostCenterType::options()),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCostCenters::route('/'),
        ];
    }
}
