<?php

namespace App\Filament\Resources\Expenditures\Schemas;

use App\Domain\Assets\ExpenditureService;
use App\Filament\Resources\Assets\AssetResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\RequestInfolist;
use App\Models\Expenditure;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExpenditureInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            RequestInfolist::employee(),
            Section::make('Rincian pengeluaran')
                ->columns(4)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('kind')->label('Jenis')->badge(),
                    TextEntry::make('category.name')->label('Kategori'),
                    TextEntry::make('vendor')->label('Vendor')->placeholder('-'),
                    TextEntry::make('costCenter.name')->label('Pusat biaya')->placeholder('-'),
                    MoneyColumn::entry('amount', 'Total diajukan'),
                    TextEntry::make('budget')
                        ->label('Anggaran divisi')
                        ->state(fn (Expenditure $record): string => app(ExpenditureService::class)->budgetWarning($record) ?? 'Tidak ada anggaran')
                        ->columnSpan(3),
                    RepeatableEntry::make('items')
                        ->label('Barang / jasa')
                        ->columnSpanFull()
                        ->state(fn (Expenditure $record): array => array_map(
                            fn (array $item): array => [...$item, 'subtotal' => (int) $item['qty'] * (int) $item['price']],
                            $record->items ?? [],
                        ))
                        ->table([
                            RepeatableEntry\TableColumn::make('Nama'),
                            RepeatableEntry\TableColumn::make('Jumlah'),
                            RepeatableEntry\TableColumn::make('Harga satuan')->alignEnd(),
                            RepeatableEntry\TableColumn::make('Subtotal')->alignEnd(),
                        ])
                        ->schema([
                            TextEntry::make('name'),
                            TextEntry::make('qty'),
                            TextEntry::make('price')->formatStateUsing(fn (mixed $state): string => Money::format((int) $state))->alignEnd(),
                            TextEntry::make('subtotal')->formatStateUsing(fn (mixed $state): string => Money::format((int) $state))->alignEnd(),
                        ]),
                ]),
            Section::make('Realisasi')
                ->columns(4)
                ->columnSpanFull()
                ->visible(fn (Expenditure $record): bool => $record->isRealized())
                ->schema([
                    MoneyColumn::entry('actual_amount', 'Nominal realisasi'),
                    TextEntry::make('realized_on')->label('Tanggal')->date('d M Y'),
                    TextEntry::make('payment_method')->label('Pembayaran')
                        ->formatStateUsing(fn (Expenditure $record): string => $record->payment_method?->label().($record->paidFromAccount ? ' ('.$record->paidFromAccount->name.')' : '')),
                    TextEntry::make('journal.number')->label('Jurnal')
                        ->url(fn (Expenditure $record): ?string => $record->journal_id ? JournalResource::getUrl('view', ['record' => $record->journal_id]) : null),
                    TextEntry::make('assets_list')->label('Aset tercatat')->columnSpanFull()
                        ->visible(fn (Expenditure $record): bool => $record->assets->isNotEmpty())
                        ->state(fn (Expenditure $record): string => $record->assets->map(fn ($asset): string => $asset->code.' '.$asset->name.' ('.$asset->status->label().')')->implode(', '))
                        ->url(fn (): string => AssetResource::getUrl('index')),
                ]),
            RequestInfolist::reason('Keperluan'),
            RequestInfolist::timeline(),
        ]);
    }
}
