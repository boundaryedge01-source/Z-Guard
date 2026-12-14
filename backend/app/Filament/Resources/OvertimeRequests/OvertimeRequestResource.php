<?php

namespace App\Filament\Resources\OvertimeRequests;

use App\Enums\RequestType;
use App\Filament\Resources\OvertimeRequests\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Pages\EditOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Pages\ListOvertimeRequests;
use App\Filament\Resources\OvertimeRequests\Pages\ViewOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Schemas\OvertimeRequestForm;
use App\Filament\Resources\OvertimeRequests\Schemas\OvertimeRequestInfolist;
use App\Filament\Resources\OvertimeRequests\Tables\OvertimeRequestsTable;
use App\Filament\Support\BaseRequestResource;
use App\Models\OvertimeRequest;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class OvertimeRequestResource extends BaseRequestResource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'overtime-requests';

    protected static ?string $modelLabel = 'pengajuan lembur';

    protected static ?string $pluralModelLabel = 'Lembur';

    public static function requestType(): RequestType
    {
        return RequestType::Overtime;
    }

    public static function form(Schema $schema): Schema
    {
        return OvertimeRequestForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OvertimeRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OvertimeRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOvertimeRequests::route('/'),
            'create' => CreateOvertimeRequest::route('/create'),
            'view' => ViewOvertimeRequest::route('/{record}'),
            'edit' => EditOvertimeRequest::route('/{record}/edit'),
        ];
    }
}
