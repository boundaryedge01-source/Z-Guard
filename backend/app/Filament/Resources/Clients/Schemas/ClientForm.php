<?php

namespace App\Filament\Resources\Clients\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ClientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data klien')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama klien')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('pic_name')
                            ->label('Nama PIC')
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Telepon PIC')
                            ->tel()
                            ->telRegex('/^[0-9+()\-.\s]{6,30}$/')
                            ->maxLength(30),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Kontrak')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        DatePicker::make('contract_start')
                            ->label('Mulai kontrak')
                            ->native(false)
                            ->displayFormat('d M Y'),
                        DatePicker::make('contract_end')
                            ->label('Akhir kontrak')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->afterOrEqual('contract_start'),
                    ]),
            ]);
    }
}
