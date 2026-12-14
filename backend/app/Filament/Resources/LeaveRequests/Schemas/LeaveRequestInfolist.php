<?php

namespace App\Filament\Resources\LeaveRequests\Schemas;

use App\Filament\Support\RequestInfolist;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeaveRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                RequestInfolist::employee(),
                Section::make('Rincian izin / cuti')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('leaveType.name')->label('Jenis'),
                        TextEntry::make('start_date')->label('Mulai')->date('l, d M Y'),
                        TextEntry::make('end_date')->label('Sampai')->date('l, d M Y'),
                        TextEntry::make('days')->label('Jumlah')->suffix(' hari'),
                        IconEntry::make('leaveType.deducts_salary')
                            ->label('Potong gaji')
                            ->boolean()
                            ->trueColor('danger')
                            ->falseColor('success'),
                        IconEntry::make('leaveType.uses_leave_balance')
                            ->label('Mengurangi saldo cuti')
                            ->boolean(),
                    ]),
                RequestInfolist::reason(),
                RequestInfolist::timeline(),
            ]);
    }
}
