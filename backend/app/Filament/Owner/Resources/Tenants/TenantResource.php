<?php

namespace App\Filament\Owner\Resources\Tenants;

use App\Filament\Owner\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Owner\Resources\Tenants\Pages\EditTenant;
use App\Filament\Owner\Resources\Tenants\Pages\ListTenants;
use App\Filament\Owner\Resources\Tenants\Schemas\TenantForm;
use App\Filament\Owner\Resources\Tenants\Tables\TenantsTable;
use App\Models\Tenant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $modelLabel = 'perusahaan';

    protected static ?string $pluralModelLabel = 'Perusahaan Penyewa';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return TenantForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TenantsTable::configure($table);
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenants::route('/'),
            'create' => CreateTenant::route('/create'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }
}
