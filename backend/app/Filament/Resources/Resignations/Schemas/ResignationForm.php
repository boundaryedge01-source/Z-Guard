<?php

namespace App\Filament\Resources\Resignations\Schemas;

use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use App\Models\Setting;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ResignationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pengajuan resign')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        RequestForm::employee(),
                        DatePicker::make('last_working_date')
                            ->label('Hari kerja terakhir')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required()
                            ->helperText(fn (): string => 'Idealnya paling cepat '.(int) Setting::get('resignation.notice_days', 30)
                                .' hari dari hari ini. HR boleh mencatat tanggal yang sudah lewat.'),
                        RequestForm::reason('Alasan resign'),
                        RequestForm::attachment(RequestType::Resignation, 'Opsional, misalnya surat pengunduran diri yang ditandatangani. Foto atau PDF, maksimal 5 MB.'),
                    ]),
            ]);
    }
}
