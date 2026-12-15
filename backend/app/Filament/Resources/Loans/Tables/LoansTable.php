<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Support\RequestTable;
use App\Models\Loan;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LoansTable
{
    public static function configure(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('amount')
                ->label('Nominal')
                ->formatStateUsing(fn (int $state): string => Money::format($state)),
            TextColumn::make('tenor_months')
                ->label('Cicilan')
                ->suffix(' bulan')
                ->sortable(),
            TextColumn::make('outstanding')
                ->label('Sisa')
                ->state(fn (Loan $record): string => $record->installments->isEmpty() ? '-' : Money::format($record->outstanding())),
        ]);
    }
}
