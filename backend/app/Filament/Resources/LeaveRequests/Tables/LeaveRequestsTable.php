<?php

namespace App\Filament\Resources\LeaveRequests\Tables;

use App\Filament\Support\RequestTable;
use App\Models\LeaveRequest;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequestsTable
{
    public static function configure(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('leaveType.name')
                ->label('Jenis')
                ->badge()
                ->color('gray'),
            TextColumn::make('start_date')
                ->label('Tanggal')
                ->formatStateUsing(fn (LeaveRequest $record): string => $record->start_date->equalTo($record->end_date)
                    ? $record->start_date->translatedFormat('d M Y')
                    : $record->start_date->translatedFormat('d M').' - '.$record->end_date->translatedFormat('d M Y'))
                ->sortable(),
            TextColumn::make('days')
                ->label('Hari')
                ->alignCenter(),
        ], [
            SelectFilter::make('leave_type_id')
                ->label('Jenis')
                ->relationship('leaveType', 'name')
                ->preload(),
            Filter::make('period')
                ->label('Tanggal izin')
                ->schema([
                    DatePicker::make('on')->label('Sedang izin pada tanggal')->native(false)->displayFormat('d M Y'),
                ])
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['on'] ?? null,
                    fn (Builder $query, string $date): Builder => $query->whereDate('start_date', '<=', substr($date, 0, 10))->whereDate('end_date', '>=', substr($date, 0, 10)),
                )),
        ]);
    }
}
