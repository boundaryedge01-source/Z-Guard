<?php

namespace App\Filament\Resources\OvertimeRequests\Tables;

use App\Enums\OvertimeDayType;
use App\Filament\Support\RequestTable;
use App\Models\OvertimeRequest;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OvertimeRequestsTable
{
    public static function configure(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('work_date')
                ->label('Tanggal')
                ->date('d M Y')
                ->sortable(),
            TextColumn::make('start_at')
                ->label('Jam')
                ->formatStateUsing(fn (OvertimeRequest $record): string => $record->start_at->format('H:i').' - '.$record->end_at->format('H:i')),
            TextColumn::make('minutes')
                ->label('Durasi')
                ->formatStateUsing(fn (OvertimeRequest $record): string => $record->hoursLabel().' jam')
                ->sortable(),
            TextColumn::make('day_type')
                ->label('Jenis hari')
                ->badge()
                ->color('gray'),
        ], [
            SelectFilter::make('day_type')
                ->label('Jenis hari')
                ->options(OvertimeDayType::class),
        ]);
    }
}
