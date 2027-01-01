<?php

namespace App\Filament\Resources\PatrolCheckpoints;

use App\Filament\Resources\PatrolCheckpoints\Pages\ManagePatrolCheckpoints;
use App\Models\Area;
use App\Models\PatrolCheckpoint;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class PatrolCheckpointResource extends Resource
{
    protected static ?string $model = PatrolCheckpoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = 'Patroli';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'patrol-checkpoints';

    protected static ?string $modelLabel = 'titik patroli';

    protected static ?string $pluralModelLabel = 'Titik Patroli';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('area_id')
                            ->label('Area')
                            ->relationship('area', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Area $record): string => $record->full_name)
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('name')
                            ->label('Nama titik')
                            ->placeholder('Contoh: Tembok Utara, Pintu Gudang')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('sort_order')
                            ->label('Urutan keliling')
                            ->integer()
                            ->minValue(0)
                            ->default(fn (): int => (int) PatrolCheckpoint::query()->max('sort_order') + 1)
                            ->helperText('Urutan tampil di aplikasi. Petugas tetap boleh memindai dengan urutan bebas.'),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->inline(false),
                        TextInput::make('latitude')
                            ->label('Latitude (opsional)')
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90),
                        TextInput::make('longitude')
                            ->label('Longitude (opsional)')
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->helperText('Bila diisi, jarak HP ke titik ikut dicatat saat pindai.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('area.client')->withCount(['scans as scans_week_count' => fn (Builder $scans) => $scans->where('scanned_at', '>=', now()->subDays(7))]))
            ->columns([
                TextColumn::make('sort_order')
                    ->label('No.')
                    ->sortable()
                    ->width('4rem'),
                TextColumn::make('name')
                    ->label('Nama titik')
                    ->weight('medium')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('area.name')
                    ->label('Area')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('scans_week_count')
                    ->label('Dipindai 7 hari terakhir')
                    ->numeric()
                    ->alignEnd()
                    ->color(fn (int $state): string => $state === 0 ? 'danger' : 'gray'),
                TextColumn::make('latitude')
                    ->label('GPS')
                    ->formatStateUsing(fn (PatrolCheckpoint $record): string => sprintf('%.5f, %.5f', $record->latitude, $record->longitude))
                    ->placeholder('Tidak diisi')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultGroup(Group::make('area.name')->label('Area')->collapsible())
            ->defaultSort('sort_order')
            ->filters([
                SelectFilter::make('area_id')
                    ->label('Area')
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                Action::make('print')
                    ->label('Cetak QR')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (PatrolCheckpoint $record): string => route('patrol.qr', ['ids' => $record->id]))
                    ->openUrlInNewTab(),
                EditAction::make(),
                ActionGroup::make([
                    Action::make('regenerate')
                        ->label('Buat ulang kode')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading(fn (PatrolCheckpoint $record): string => 'Buat ulang QR '.$record->name.'?')
                        ->modalDescription('QR lama langsung tidak berlaku. Cetak dan tempel QR baru sebelum patroli berikutnya.')
                        ->modalSubmitActionLabel('Buat ulang')
                        ->authorize(fn (PatrolCheckpoint $record): bool => auth()->user()?->can('update', $record) ?? false)
                        ->action(function (PatrolCheckpoint $record): void {
                            $record->regenerateCode();
                            Notification::make()->title('Kode QR baru dibuat')->body('Cetak ulang QR titik ini.')->success()->send();
                        }),
                    DeleteAction::make()
                        ->modalDescription('Riwayat pindaian titik ini ikut terhapus. Untuk berhenti memakainya tanpa menghapus riwayat, matikan "Aktif".'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('print')
                        ->label('Cetak QR terpilih')
                        ->icon(Heroicon::OutlinedPrinter)
                        ->action(fn (Collection $records, BulkAction $action) => $action->redirect(route('patrol.qr', ['ids' => $records->pluck('id')->implode(',')])))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('Belum ada titik patroli')
            ->emptyStateDescription('Tambahkan titik (mis. keempat sisi tembok gedung), cetak QR-nya, lalu tempel di lokasi. Atur jumlah ronde per shift di menu Area.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePatrolCheckpoints::route('/'),
        ];
    }
}
