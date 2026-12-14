<?php

namespace App\Filament\Resources\Resignations\Tables;

use App\Filament\Support\RequestTable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ResignationsTable
{
    public static function configure(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('employee.department.name')
                ->label('Divisi')
                ->placeholder('-'),
            TextColumn::make('last_working_date')
                ->label('Hari kerja terakhir')
                ->date('d M Y')
                ->sortable(),
            TextColumn::make('applied_at')
                ->label('Dinonaktifkan')
                ->date('d M Y')
                ->placeholder('-'),
        ]);
    }
}
