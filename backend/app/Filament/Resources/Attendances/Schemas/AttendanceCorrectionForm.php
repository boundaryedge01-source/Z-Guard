<?php

namespace App\Filament\Resources\Attendances\Schemas;

use App\Enums\AttendanceStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Koreksi absensi oleh admin HR (mis. salah status). Jam & foto tetap dari aplikasi.
 */
class AttendanceCorrectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Koreksi absensi')
                    ->description('Jam, lokasi, dan foto berasal dari aplikasi dan tidak bisa diubah. Wajib isi catatan alasan koreksi.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('status')
                            ->label('Status')
                            ->options(AttendanceStatus::class)
                            ->required(),
                        TextInput::make('late_minutes')
                            ->label('Terlambat')
                            ->suffix('menit')
                            ->integer()
                            ->minValue(0)
                            ->required(),
                        TextInput::make('early_leave_minutes')
                            ->label('Pulang cepat')
                            ->suffix('menit')
                            ->integer()
                            ->minValue(0)
                            ->required(),
                        Textarea::make('note')
                            ->label('Catatan koreksi')
                            ->required()
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
