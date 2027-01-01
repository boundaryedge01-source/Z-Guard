<?php

namespace App\Filament\Resources\SupplyRequests\Schemas;

use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplyRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Permintaan barang untuk pos')
                    ->description('Yang dikirim barangnya, bukan uang. Disetujui atasan langsung petugas.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        RequestForm::employee(),
                        TextInput::make('item_name')
                            ->label('Nama barang')
                            ->placeholder('Contoh: Baterai senter AA')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('quantity')
                            ->label('Jumlah')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(999)
                            ->default(1)
                            ->required(),
                        TextInput::make('unit')
                            ->label('Satuan')
                            ->placeholder('buah, pak, rim')
                            ->maxLength(20),
                        RequestForm::reason('Untuk apa barang ini dibutuhkan'),
                        RequestForm::attachment(RequestType::SupplyRequest, 'Opsional, misalnya foto senter yang rusak.'),
                    ]),
            ]);
    }
}
