<?php

namespace App\Filament\Resources\AttendanceCorrections\Tables;

use App\Filament\Support\RequestTable;
use App\Models\AttendanceCorrection;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AttendanceCorrectionsTable
{
    public static function configure(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('work_date')
                ->label('Tanggal kerja')
                ->date('d M Y')
                ->sortable(),
            TextColumn::make('requested_status')
                ->label('Menjadi')
                ->badge(),
            TextColumn::make('requested_check_in')
                ->label('Jam')
                ->state(fn (AttendanceCorrection $record): string => collect([$record->requested_check_in, $record->requested_check_out])
                    ->map(fn (?string $time): string => $time ? substr($time, 0, 5) : '--:--')
                    ->implode(' - ')),
        ]);
    }
}
