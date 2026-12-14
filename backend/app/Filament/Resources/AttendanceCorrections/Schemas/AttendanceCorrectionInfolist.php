<?php

namespace App\Filament\Resources\AttendanceCorrections\Schemas;

use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Support\RequestInfolist;
use App\Models\AttendanceCorrection;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AttendanceCorrectionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                RequestInfolist::employee(),
                Section::make('Data absensi saat ini')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('work_date')->label('Tanggal kerja')->date('l, d M Y'),
                        TextEntry::make('attendance.status')
                            ->label('Status')
                            ->badge()
                            ->placeholder('Belum ada absen')
                            ->url(fn (AttendanceCorrection $record): ?string => $record->attendance_id
                                ? AttendanceResource::getUrl('view', ['record' => $record->attendance_id])
                                : null),
                        TextEntry::make('attendance.check_in_at')->label('Masuk')->time('H:i')->placeholder('-'),
                        TextEntry::make('attendance.check_out_at')->label('Pulang')->time('H:i')->placeholder('-'),
                        TextEntry::make('attendance.shift.label')->label('Shift')->placeholder('-'),
                    ]),
                Section::make('Koreksi yang diajukan')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('requested_status')->label('Status')->badge(),
                        TextEntry::make('shift.label')->label('Shift')->placeholder('Tidak berubah'),
                        TextEntry::make('requested_check_in')
                            ->label('Masuk')
                            ->formatStateUsing(fn (?string $state): string => $state ? substr($state, 0, 5) : 'Tidak berubah')
                            ->placeholder('Tidak berubah'),
                        TextEntry::make('requested_check_out')
                            ->label('Pulang')
                            ->formatStateUsing(fn (?string $state): string => $state ? substr($state, 0, 5) : 'Tidak berubah')
                            ->placeholder('Tidak berubah'),
                    ]),
                RequestInfolist::reason(),
                RequestInfolist::timeline(),
            ]);
    }
}
