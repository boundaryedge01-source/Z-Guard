<?php

namespace App\Filament\Resources\Shifts;

use App\Filament\Resources\Shifts\Pages\ManageShifts;
use App\Models\Shift;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'shift';

    protected static ?string $pluralModelLabel = 'Shift Kerja';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama shift')
                    ->required()
                    ->maxLength(255),
                TextInput::make('late_tolerance_minutes')
                    ->label('Toleransi terlambat')
                    ->suffix('menit')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                TimePicker::make('start_time')
                    ->label('Jam masuk')
                    ->seconds(false)
                    ->required(),
                TimePicker::make('end_time')
                    ->label('Jam pulang')
                    ->seconds(false)
                    ->helperText('Bila lebih awal dari jam masuk, shift dianggap lintas hari.')
                    ->required(),
                Select::make('areas')
                    ->label('Berlaku di area')
                    ->relationship('areas', 'name')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->helperText('Pegawai di area yang tidak punya shift khusus boleh memilih semua shift aktif.')
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama shift')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('start_time')
                    ->label('Masuk')
                    ->time('H:i')
                    ->sortable(),
                TextColumn::make('end_time')
                    ->label('Pulang')
                    ->time('H:i')
                    ->description(fn (Shift $record): ?string => $record->crossesMidnight() ? 'lintas hari' : null),
                TextColumn::make('late_tolerance_minutes')
                    ->label('Toleransi')
                    ->suffix(' menit'),
                TextColumn::make('areas.name')
                    ->label('Area')
                    ->badge()
                    ->limitList(3)
                    ->placeholder('Semua area'),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultSort('start_time')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShifts::route('/'),
        ];
    }
}
