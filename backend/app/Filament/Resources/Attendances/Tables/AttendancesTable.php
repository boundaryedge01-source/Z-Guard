<?php

namespace App\Filament\Resources\Attendances\Tables;

use App\Enums\AttendanceStatus;
use App\Models\Area;
use App\Models\Attendance;
use App\Support\Crypto\EncryptedFiles;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AttendancesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('work_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('employee.name')
                    ->label('Pegawai')
                    ->description(fn (Attendance $record): ?string => $record->employee?->nip)
                    ->searchable(['name', 'nip']),
                TextColumn::make('area.name')
                    ->label('Area')
                    ->toggleable(),
                TextColumn::make('shift.name')
                    ->label('Shift')
                    ->description(fn (Attendance $record): ?string => $record->scheduled_start
                        ? $record->scheduled_start->format('H:i').' - '.$record->scheduled_end?->format('H:i')
                        : null),
                ImageColumn::make('check_in_photo')
                    ->label('Foto')
                    ->state(fn (Attendance $record): ?string => app(EncryptedFiles::class)->temporaryUrl($record->check_in_photo))
                    ->circular()
                    ->toggleable(),
                TextColumn::make('check_in_at')
                    ->label('Masuk')
                    ->time('H:i')
                    ->description(fn (Attendance $record): ?string => $record->check_in_distance_m !== null ? "{$record->check_in_distance_m} m" : null)
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('check_out_at')
                    ->label('Pulang')
                    ->time('H:i')
                    ->description(fn (Attendance $record): ?string => $record->check_out_distance_m !== null ? "{$record->check_out_distance_m} m" : null)
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('late_minutes')
                    ->label('Telat')
                    ->suffix(' mnt')
                    ->color(fn (int $state): ?string => $state > 0 ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('early_leave_minutes')
                    ->label('Plg cepat')
                    ->suffix(' mnt')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('check_in_at', 'desc')
            ->filters([
                Filter::make('work_date')
                    ->label('Tanggal')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Dari tanggal')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->default(now()->startOfMonth()),
                        DatePicker::make('until')
                            ->label('Sampai tanggal')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->default(now()),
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
                    ->getOptionLabelFromRecordUsing(fn (Area $record): string => $record->full_name)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('shift_id')
                    ->label('Shift')
                    ->relationship('shift', 'name')
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(AttendanceStatus::class)
                    ->multiple(),
                SelectFilter::make('department')
                    ->label('Departemen')
                    ->relationship('employee.department', 'name')
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->label('Koreksi'),
            ]);
    }
}
