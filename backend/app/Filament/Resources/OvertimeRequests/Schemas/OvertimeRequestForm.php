<?php

namespace App\Filament\Resources\OvertimeRequests\Schemas;

use App\Enums\OvertimeDayType;
use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OvertimeRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pengajuan lembur')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        RequestForm::employee(),
                        DatePicker::make('work_date')
                            ->label('Tanggal lembur')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required(),
                        TimePicker::make('start_time')
                            ->label('Jam mulai')
                            ->seconds(false)
                            ->required(),
                        TimePicker::make('end_time')
                            ->label('Jam selesai')
                            ->seconds(false)
                            ->required()
                            ->helperText('Bila lebih kecil dari jam mulai, dihitung sampai keesokan harinya.'),
                        Select::make('day_type')
                            ->label('Jenis hari')
                            ->options(OvertimeDayType::class)
                            ->placeholder('Otomatis dari kalender')
                            ->helperText('Kosongkan agar ditentukan otomatis: libur resmi dari daftar hari libur, Minggu = hari istirahat.'),
                        RequestForm::reason('Pekerjaan yang dilakukan'),
                        RequestForm::attachment(RequestType::Overtime, 'Opsional, misalnya surat perintah lembur. Foto atau PDF, maksimal 5 MB.'),
                    ]),
            ]);
    }
}
