<?php

namespace App\Filament\Resources\SupplyRequests;

use App\Enums\RequestType;
use App\Filament\Resources\SupplyRequests\Pages\CreateSupplyRequest;
use App\Filament\Resources\SupplyRequests\Pages\EditSupplyRequest;
use App\Filament\Resources\SupplyRequests\Pages\ListSupplyRequests;
use App\Filament\Resources\SupplyRequests\Pages\ViewSupplyRequest;
use App\Filament\Resources\SupplyRequests\Schemas\SupplyRequestForm;
use App\Filament\Resources\SupplyRequests\Schemas\SupplyRequestInfolist;
use App\Filament\Resources\SupplyRequests\Tables\SupplyRequestsTable;
use App\Filament\Support\BaseRequestResource;
use App\Models\SupplyRequest;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class SupplyRequestResource extends BaseRequestResource
{
    protected static ?string $model = SupplyRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Pos';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'supply-requests';

    protected static ?string $modelLabel = 'permintaan barang';

    protected static ?string $pluralModelLabel = 'Permintaan Barang';

    public static function requestType(): RequestType
    {
        return RequestType::SupplyRequest;
    }

    public static function form(Schema $schema): Schema
    {
        return SupplyRequestForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SupplyRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SupplyRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplyRequests::route('/'),
            'create' => CreateSupplyRequest::route('/create'),
            'view' => ViewSupplyRequest::route('/{record}'),
            'edit' => EditSupplyRequest::route('/{record}/edit'),
        ];
    }
}
