<?php

namespace App\Filament\Resources\Resignations;

use App\Enums\Module;
use App\Enums\RequestType;
use App\Filament\Resources\Resignations\Pages\CreateResignation;
use App\Filament\Resources\Resignations\Pages\EditResignation;
use App\Filament\Resources\Resignations\Pages\ListResignations;
use App\Filament\Resources\Resignations\Pages\ViewResignation;
use App\Filament\Resources\Resignations\Schemas\ResignationForm;
use App\Filament\Resources\Resignations\Schemas\ResignationInfolist;
use App\Filament\Resources\Resignations\Tables\ResignationsTable;
use App\Filament\Support\BaseRequestResource;
use App\Models\Resignation;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ResignationResource extends BaseRequestResource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Resignation->enabled() && parent::canAccess();
    }

    protected static ?string $model = Resignation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowRightStartOnRectangle;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'resignations';

    protected static ?string $modelLabel = 'pengajuan resign';

    protected static ?string $pluralModelLabel = 'Resign';

    public static function requestType(): RequestType
    {
        return RequestType::Resignation;
    }

    public static function form(Schema $schema): Schema
    {
        return ResignationForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ResignationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ResignationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResignations::route('/'),
            'create' => CreateResignation::route('/create'),
            'view' => ViewResignation::route('/{record}'),
            'edit' => EditResignation::route('/{record}/edit'),
        ];
    }
}
