<?php

namespace App\Filament\Resources\SupplyRequests\Schemas;

use App\Filament\Support\RequestInfolist;
use App\Models\SupplyRequest;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplyRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                RequestInfolist::employee(),
                Section::make('Barang')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('item_name')->label('Nama barang')->weight('semibold'),
                        TextEntry::make('quantity')
                            ->label('Jumlah')
                            ->formatStateUsing(fn (SupplyRequest $record): string => trim($record->quantity.' '.$record->unit)),
                        TextEntry::make('area.full_name')->label('Untuk pos')->placeholder('-'),
                        TextEntry::make('delivery')
                            ->label('Pengiriman')
                            ->badge()
                            ->state(fn (SupplyRequest $record): string => $record->deliveryLabel() ?? 'Menunggu persetujuan')
                            ->color(fn (SupplyRequest $record): string => match ($record->deliveryStatus()) {
                                'to_ship' => 'warning',
                                'shipped' => 'info',
                                'received' => 'success',
                                default => 'gray',
                            }),
                        TextEntry::make('shipped_at')
                            ->label('Dikirim')
                            ->visible(fn (SupplyRequest $record): bool => $record->shipped_at !== null)
                            ->formatStateUsing(fn (SupplyRequest $record): string => $record->shipped_at->format('d M Y, H:i').' oleh '.($record->shipper?->name ?? '-')),
                        TextEntry::make('shipping_note')->label('Catatan pengiriman')->placeholder('-')
                            ->visible(fn (SupplyRequest $record): bool => $record->shipped_at !== null),
                        TextEntry::make('received_at')->label('Diterima petugas')->dateTime('d M Y, H:i')
                            ->visible(fn (SupplyRequest $record): bool => $record->received_at !== null),
                    ]),
                RequestInfolist::reason('Untuk apa barang ini dibutuhkan'),
                RequestInfolist::timeline(),
            ]);
    }
}
