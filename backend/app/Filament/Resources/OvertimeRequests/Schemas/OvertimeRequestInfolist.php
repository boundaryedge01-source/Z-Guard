<?php

namespace App\Filament\Resources\OvertimeRequests\Schemas;

use App\Domain\Overtime\OvertimeCalculator;
use App\Filament\Support\RequestInfolist;
use App\Models\OvertimeRequest;
use App\Models\Setting;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OvertimeRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                RequestInfolist::employee(),
                Section::make('Rincian lembur')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('work_date')->label('Tanggal')->date('l, d M Y'),
                        TextEntry::make('start_at')
                            ->label('Jam')
                            ->formatStateUsing(fn (OvertimeRequest $record): string => $record->start_at->format('H:i').' - '.$record->end_at->format('H:i')
                                .($record->end_at->isSameDay($record->start_at) ? '' : ' (+1 hari)')),
                        TextEntry::make('minutes')
                            ->label('Durasi')
                            ->formatStateUsing(fn (OvertimeRequest $record): string => $record->hoursLabel().' jam'),
                        TextEntry::make('day_type')->label('Jenis hari')->badge()->color('gray'),
                        TextEntry::make('breakdown')
                            ->label('Pengali upah (informasi, dihitung di payroll)')
                            ->state(fn (OvertimeRequest $record): string => self::breakdown($record))
                            ->columnSpan(3),
                        TextEntry::make('weighted_hours')
                            ->label('Jam setelah pengali')
                            ->state(fn (OvertimeRequest $record): string => number_format(
                                OvertimeCalculator::weightedHours($record->minutes, $record->day_type, self::workdaysPerWeek()),
                                2,
                                ',',
                                '.',
                            ).' jam'),
                    ]),
                RequestInfolist::reason('Pekerjaan yang dilakukan'),
                RequestInfolist::timeline(),
            ]);
    }

    private static function breakdown(OvertimeRequest $record): string
    {
        return collect(OvertimeCalculator::breakdown($record->minutes, $record->day_type, self::workdaysPerWeek()))
            ->map(fn (array $row): string => str_replace('.', ',', (string) $row['hours']).' jam x '.str_replace('.', ',', (string) $row['multiplier']))
            ->implode(' + ');
    }

    private static function workdaysPerWeek(): int
    {
        return (int) Setting::get('overtime.workdays_per_week', 6);
    }
}
