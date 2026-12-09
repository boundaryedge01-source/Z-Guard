<?php

namespace App\Filament\Resources\LeaveTypes;

use App\Enums\AttendanceStatus;
use App\Filament\Resources\LeaveTypes\Pages\ManageLeaveTypes;
use App\Models\LeaveType;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class LeaveTypeResource extends Resource
{
    protected static ?string $model = LeaveType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 8;

    protected static ?string $modelLabel = 'jenis izin';

    protected static ?string $pluralModelLabel = 'Jenis Izin & Cuti';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Kode')
                    ->required()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state): string => strtoupper($state)),
                TextInput::make('name')
                    ->label('Nama')
                    ->required()
                    ->maxLength(255),
                Select::make('attendance_status')
                    ->label('Dicatat di absensi sebagai')
                    ->options([
                        AttendanceStatus::Izin->value => AttendanceStatus::Izin->label(),
                        AttendanceStatus::Sakit->value => AttendanceStatus::Sakit->label(),
                        AttendanceStatus::Cuti->value => AttendanceStatus::Cuti->label(),
                    ])
                    ->required(),
                TextInput::make('quota_days')
                    ->label('Kuota hari per pengajuan / tahun')
                    ->integer()
                    ->minValue(0)
                    ->helperText('Kosongkan bila tidak dibatasi.'),
                Toggle::make('deducts_salary')
                    ->label('Potong gaji')
                    ->helperText('Aktifkan untuk izin yang memotong gaji (mis. acara keluarga, izin pribadi).'),
                Toggle::make('requires_attachment')
                    ->label('Wajib lampiran'),
                Toggle::make('uses_leave_balance')
                    ->label('Mengurangi saldo cuti tahunan'),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->badge()
                    ->color('gray')
                    ->searchable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(),
                TextColumn::make('attendance_status')
                    ->label('Status absensi')
                    ->formatStateUsing(fn (string $state): string => AttendanceStatus::from($state)->label()),
                IconColumn::make('deducts_salary')
                    ->label('Potong gaji')
                    ->boolean()
                    ->trueColor('danger')
                    ->falseColor('success'),
                IconColumn::make('requires_attachment')
                    ->label('Lampiran')
                    ->boolean(),
                IconColumn::make('uses_leave_balance')
                    ->label('Saldo cuti')
                    ->boolean(),
                TextColumn::make('quota_days')
                    ->label('Kuota')
                    ->placeholder('-'),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('deducts_salary')
                    ->label('Potong gaji'),
                TernaryFilter::make('is_active')
                    ->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLeaveTypes::route('/'),
        ];
    }
}
