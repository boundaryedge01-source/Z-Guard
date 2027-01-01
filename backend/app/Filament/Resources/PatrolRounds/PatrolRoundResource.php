<?php

namespace App\Filament\Resources\PatrolRounds;

use App\Enums\PatrolRoundStatus;
use App\Filament\Resources\PatrolRounds\Pages\ListPatrolRounds;
use App\Filament\Resources\PatrolRounds\Pages\ViewPatrolRound;
use App\Models\PatrolRound;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PatrolRoundResource extends Resource
{
    protected static ?string $model = PatrolRound::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Patroli';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'patrol-rounds';

    protected static ?string $modelLabel = 'ronde patroli';

    protected static ?string $pluralModelLabel = 'Riwayat Patroli';

    /**
     * Supervisor hanya melihat ronde anak buahnya.
     *
     * @return Builder<PatrolRound>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['employee', 'area.client', 'shift'])
            ->withExists(['scans as has_anomaly' => fn (Builder $scans) => $scans->where('is_anomaly', true)]);

        /** @var User|null $user */
        $user = auth()->user();
        if ($user?->isScopedToTeam()) {
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('supervisor_id', $user->employee_id ?? 0));
        }

        return $query;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ronde')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('employee.name')
                            ->label('Petugas')
                            ->helperText(fn (PatrolRound $record): ?string => $record->employee?->nip),
                        TextEntry::make('area.full_name')->label('Area'),
                        TextEntry::make('shift.name')->label('Shift')->placeholder('-'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->state(fn (PatrolRound $record): PatrolRoundStatus => $record->statusAt()),
                        TextEntry::make('work_date')->label('Tanggal kerja')->date('l, d M Y'),
                        TextEntry::make('round_no')
                            ->label('Ronde')
                            ->formatStateUsing(fn (PatrolRound $record): string => "{$record->round_no} dari {$record->rounds_total}"),
                        TextEntry::make('window_start')
                            ->label('Jadwal')
                            ->formatStateUsing(fn (PatrolRound $record): string => $record->window_start->format('H:i').' - '.$record->window_end->format('H:i')
                                .($record->window_end->isSameDay($record->window_start) ? '' : ' (+1 hari)')),
                        TextEntry::make('scans_count')
                            ->label('Titik dipindai')
                            ->formatStateUsing(fn (PatrolRound $record): string => "{$record->scans_count} dari {$record->checkpoints_total}"),
                    ]),
                Section::make('Titik patroli')
                    ->description('Foto, jam, dan catatan petugas di tiap titik. Titik yang belum dipindai ditandai abu-abu.')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('checkpoints')
                            ->hiddenLabel()
                            ->view('filament.patrol.round-checkpoints'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('work_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('employee.name')
                    ->label('Petugas')
                    ->description(fn (PatrolRound $record): ?string => $record->employee?->nip)
                    ->searchable(['name', 'nip']),
                TextColumn::make('area.name')
                    ->label('Area')
                    ->toggleable(),
                TextColumn::make('round_no')
                    ->label('Ronde')
                    ->formatStateUsing(fn (PatrolRound $record): string => "{$record->round_no}/{$record->rounds_total}")
                    ->description(fn (PatrolRound $record): string => $record->window_start->format('H:i').'-'.$record->window_end->format('H:i')),
                TextColumn::make('scans_count')
                    ->label('Titik')
                    ->formatStateUsing(fn (PatrolRound $record): string => "{$record->scans_count}/{$record->checkpoints_total}")
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (PatrolRound $record): PatrolRoundStatus => $record->statusAt()),
                TextColumn::make('has_anomaly')
                    ->label('Kejanggalan')
                    ->badge()
                    ->color('danger')
                    ->formatStateUsing(fn (bool $state): ?string => $state ? 'Ada' : null)
                    ->placeholder(''),
            ])
            ->defaultSort('window_start', 'desc')
            ->filters([
                Filter::make('work_date')
                    ->label('Tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->native(false)->displayFormat('d M Y'),
                        DatePicker::make('until')->label('Sampai tanggal')->native(false)->displayFormat('d M Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('work_date', '>=', substr($date, 0, 10)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('work_date', '<=', substr($date, 0, 10))))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['from'] ?? null) {
                            $indicators[] = Indicator::make('Dari '.now()->parse($data['from'])->format('d M Y'))->removeField('from');
                        }
                        if ($data['until'] ?? null) {
                            $indicators[] = Indicator::make('Sampai '.now()->parse($data['until'])->format('d M Y'))->removeField('until');
                        }

                        return $indicators;
                    }),
                SelectFilter::make('area_id')
                    ->label('Area')
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(PatrolRoundStatus::options())
                    ->multiple(),
                TernaryFilter::make('anomaly')
                    ->label('Kejanggalan')
                    ->trueLabel('Ada kejanggalan')
                    ->falseLabel('Tanpa kejanggalan')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('scans', fn (Builder $scans) => $scans->where('is_anomaly', true)),
                        false: fn (Builder $query) => $query->whereDoesntHave('scans', fn (Builder $scans) => $scans->where('is_anomaly', true)),
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading('Belum ada ronde patroli')
            ->emptyStateDescription('Ronde dibuat otomatis saat petugas absen masuk di area yang punya titik patroli dan jadwal ronde (menu Area).');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPatrolRounds::route('/'),
            'view' => ViewPatrolRound::route('/{record}'),
        ];
    }
}
