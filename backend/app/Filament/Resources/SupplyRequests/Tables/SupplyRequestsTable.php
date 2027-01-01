<?php

namespace App\Filament\Resources\SupplyRequests\Tables;

use App\Enums\RequestStatus;
use App\Filament\Support\RequestTable;
use App\Models\SupplyRequest;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SupplyRequestsTable
{
    public static function configure(Table $table): Table
    {
        return RequestTable::configure($table, [
            TextColumn::make('item_name')
                ->label('Barang')
                ->weight('medium')
                ->description(fn (SupplyRequest $record): string => trim($record->quantity.' '.$record->unit))
                ->searchable(),
            TextColumn::make('area.name')
                ->label('Pos')
                ->toggleable(),
            TextColumn::make('delivery')
                ->label('Pengiriman')
                ->badge()
                ->state(fn (SupplyRequest $record): ?string => $record->deliveryLabel())
                ->color(fn (SupplyRequest $record): string => match ($record->deliveryStatus()) {
                    'to_ship' => 'warning',
                    'shipped' => 'info',
                    'received' => 'success',
                    default => 'gray',
                })
                ->placeholder('-'),
        ], [
            SelectFilter::make('delivery')
                ->label('Pengiriman')
                ->options([
                    'to_ship' => 'Menunggu dikirim',
                    'shipped' => 'Sudah dikirim',
                    'received' => 'Sudah diterima',
                ])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'to_ship' => $query->where('status', RequestStatus::Approved->value)->whereNull('shipped_at'),
                    'shipped' => $query->whereNotNull('shipped_at')->whereNull('received_at'),
                    'received' => $query->whereNotNull('received_at'),
                    default => $query,
                }),
        ]);
    }
}
