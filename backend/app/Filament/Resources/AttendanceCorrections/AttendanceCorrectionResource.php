<?php

namespace App\Filament\Resources\AttendanceCorrections;

use App\Enums\RequestType;
use App\Filament\Resources\AttendanceCorrections\Pages\CreateAttendanceCorrection;
use App\Filament\Resources\AttendanceCorrections\Pages\EditAttendanceCorrection;
use App\Filament\Resources\AttendanceCorrections\Pages\ListAttendanceCorrections;
use App\Filament\Resources\AttendanceCorrections\Pages\ViewAttendanceCorrection;
use App\Filament\Resources\AttendanceCorrections\Schemas\AttendanceCorrectionInfolist;
use App\Filament\Resources\AttendanceCorrections\Schemas\AttendanceCorrectionRequestForm;
use App\Filament\Resources\AttendanceCorrections\Tables\AttendanceCorrectionsTable;
use App\Filament\Support\BaseRequestResource;
use App\Models\AttendanceCorrection;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class AttendanceCorrectionResource extends BaseRequestResource
{
    protected static ?string $model = AttendanceCorrection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'attendance-corrections';

    protected static ?string $modelLabel = 'koreksi absensi';

    protected static ?string $pluralModelLabel = 'Koreksi Absensi';

    public static function requestType(): RequestType
    {
        return RequestType::AttendanceCorrection;
    }

    public static function form(Schema $schema): Schema
    {
        return AttendanceCorrectionRequestForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AttendanceCorrectionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AttendanceCorrectionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendanceCorrections::route('/'),
            'create' => CreateAttendanceCorrection::route('/create'),
            'view' => ViewAttendanceCorrection::route('/{record}'),
            'edit' => EditAttendanceCorrection::route('/{record}/edit'),
        ];
    }
}
