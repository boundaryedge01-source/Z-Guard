<?php

namespace App\Filament\Resources\Areas\Schemas;

use App\Filament\Resources\Areas\AreaResource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class AreaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data area')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('client_id')
                            ->label('Klien')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->helperText('Kosongkan untuk area internal (kantor sendiri).'),
                        Select::make('branch_id')
                            ->label('Cabang')
                            ->relationship('branch', 'name')
                            ->searchable()
                            ->preload(),
                        TextInput::make('name')
                            ->label('Nama area')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Lokasi absensi')
                    ->description('Pegawai hanya bisa absen bila berada di dalam radius dari titik ini. Salin koordinat dari Google Maps (klik kanan pada peta).')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('latitude')
                            ->label('Latitude')
                            ->required()
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->live(onBlur: true),
                        TextInput::make('longitude')
                            ->label('Longitude')
                            ->required()
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->live(onBlur: true),
                        TextInput::make('radius_m')
                            ->label('Radius')
                            ->suffix('meter')
                            ->required()
                            ->integer()
                            ->minValue(10)
                            ->maxValue(5000)
                            ->default(100),
                        Text::make(function (Get $get): HtmlString|string {
                            $url = AreaResource::mapUrl(
                                is_numeric($get('latitude')) ? (float) $get('latitude') : null,
                                is_numeric($get('longitude')) ? (float) $get('longitude') : null,
                            );

                            return $url
                                ? new HtmlString('<a href="'.e($url).'" target="_blank" rel="noopener" class="text-primary-600 underline">Cek titik di Google Maps</a>')
                                : 'Isi latitude dan longitude untuk melihat titik di peta.';
                        })
                            ->columnSpanFull(),
                    ]),
                Section::make('Shift')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('shifts')
                            ->label('Shift yang berlaku di area ini')
                            ->relationship('shifts', 'name', fn ($query) => $query->where('is_active', true))
                            ->multiple()
                            ->preload()
                            ->helperText('Kosongkan agar pegawai bisa memilih semua shift aktif.'),
                    ]),
            ]);
    }
}
