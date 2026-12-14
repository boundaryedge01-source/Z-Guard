<?php

namespace App\Filament\Resources\Attendances\Schemas;

use App\Filament\Resources\Areas\AreaResource;
use App\Models\Attendance;
use App\Support\Crypto\EncryptedFiles;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AttendanceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Pegawai & jadwal')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('employee.nip')
                            ->label('NIP'),
                        TextEntry::make('employee.name')
                            ->label('Nama'),
                        TextEntry::make('work_date')
                            ->label('Tanggal kerja')
                            ->date('l, d M Y'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge(),
                        TextEntry::make('area.full_name')
                            ->label('Area'),
                        TextEntry::make('shift.label')
                            ->label('Shift'),
                        TextEntry::make('late_minutes')
                            ->label('Terlambat')
                            ->suffix(' menit'),
                        TextEntry::make('early_leave_minutes')
                            ->label('Pulang cepat')
                            ->suffix(' menit'),
                        TextEntry::make('note')
                            ->label('Catatan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),
                self::checkSection('in', 'Absen masuk'),
                self::checkSection('out', 'Absen pulang'),
                Section::make('Perangkat')
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        TextEntry::make('device_info')
                            ->label('Info perangkat')
                            ->placeholder('-'),
                    ]),
            ]);
    }

    private static function checkSection(string $type, string $title): Section
    {
        return Section::make($title)
            ->columns(2)
            ->columnSpan(1)
            ->schema([
                ImageEntry::make("check_{$type}_photo")
                    ->label('Foto selfie')
                    ->state(fn (Attendance $record): ?string => app(EncryptedFiles::class)->temporaryUrl($record->{"check_{$type}_photo"}))
                    ->imageHeight(260)
                    ->placeholder(fn (Attendance $record): string => $record->{"check_{$type}_at"} ? 'Tidak ada foto' : 'Belum absen')
                    ->columnSpanFull(),
                TextEntry::make("check_{$type}_at")
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->placeholder('-'),
                TextEntry::make("check_{$type}_distance_m")
                    ->label('Jarak dari titik area')
                    ->suffix(' m')
                    ->placeholder('-'),
                TextEntry::make("check_{$type}_location")
                    ->label('Koordinat')
                    ->state(fn (Attendance $record): ?string => $record->{"check_{$type}_lat"} === null
                        ? null
                        : sprintf('%.6f, %.6f', $record->{"check_{$type}_lat"}, $record->{"check_{$type}_lng"}))
                    ->url(fn (Attendance $record): ?string => AreaResource::mapUrl($record->{"check_{$type}_lat"}, $record->{"check_{$type}_lng"}), shouldOpenInNewTab: true)
                    ->color('primary')
                    ->placeholder('-')
                    ->columnSpanFull(),
            ]);
    }
}
