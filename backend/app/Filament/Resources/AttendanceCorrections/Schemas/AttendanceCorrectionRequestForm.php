<?php

namespace App\Filament\Resources\AttendanceCorrections\Schemas;

use App\Enums\AttendanceStatus;
use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use App\Models\AttendanceCorrection;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class AttendanceCorrectionRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        $isPresent = fn (Get $get): bool => self::statusValue($get('requested_status')) === AttendanceStatus::Hadir->value;

        return $schema
            ->components([
                Section::make('Pengajuan koreksi absensi')
                    ->description('Untuk izin, sakit, atau cuti gunakan menu Izin & Cuti.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        RequestForm::employee(),
                        DatePicker::make('work_date')
                            ->label('Tanggal kerja')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->maxDate(now())
                            ->required(),
                        Select::make('requested_status')
                            ->label('Status yang benar')
                            ->options(collect(AttendanceCorrection::ALLOWED_STATUSES)
                                ->mapWithKeys(fn (AttendanceStatus $status): array => [$status->value => $status->label()])
                                ->all())
                            ->default(AttendanceStatus::Hadir->value)
                            ->required()
                            ->live(),
                        Select::make('shift_id')
                            ->label('Shift')
                            ->relationship('shift', 'name', fn (Builder $query): Builder => $query->where('is_active', true))
                            ->getOptionLabelFromRecordUsing(fn ($record): string => $record->label)
                            ->preload()
                            ->helperText('Kosongkan bila sudah ada absen dengan shift yang benar.')
                            ->visible($isPresent),
                        TimePicker::make('requested_check_in')
                            ->label('Jam masuk yang benar')
                            ->seconds(false)
                            ->visible($isPresent),
                        TimePicker::make('requested_check_out')
                            ->label('Jam pulang yang benar')
                            ->seconds(false)
                            ->visible($isPresent),
                        RequestForm::reason(),
                        RequestForm::attachment(RequestType::AttendanceCorrection, 'Opsional, misalnya foto buku jaga atau berita acara. Foto atau PDF, maksimal 5 MB.'),
                    ]),
            ]);
    }

    private static function statusValue(mixed $state): ?string
    {
        return $state instanceof AttendanceStatus ? $state->value : $state;
    }
}
