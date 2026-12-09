<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class TodayAttendancesTable extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Absensi hari ini';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Attendance::class) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => AttendanceResource::getEloquentQuery()
                ->with(['employee', 'area', 'shift'])
                ->whereDate('work_date', now()->toDateString()))
            ->defaultSort('check_in_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada absensi hari ini')
            ->columns([
                TextColumn::make('employee.name')
                    ->label('Pegawai')
                    ->description(fn (Attendance $record): ?string => $record->employee?->nip)
                    ->searchable(['name', 'nip']),
                TextColumn::make('area.name')
                    ->label('Area'),
                TextColumn::make('shift.name')
                    ->label('Shift'),
                TextColumn::make('check_in_at')
                    ->label('Masuk')
                    ->time('H:i')
                    ->sortable(),
                TextColumn::make('check_out_at')
                    ->label('Pulang')
                    ->time('H:i')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('late_minutes')
                    ->label('Telat')
                    ->suffix(' mnt')
                    ->color(fn (int $state): ?string => $state > 0 ? 'danger' : null),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Detail')
                    ->url(fn (Attendance $record): string => AttendanceResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
