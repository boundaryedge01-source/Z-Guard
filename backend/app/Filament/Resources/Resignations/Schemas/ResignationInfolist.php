<?php

namespace App\Filament\Resources\Resignations\Schemas;

use App\Domain\Requests\ResignationService;
use App\Enums\RequestStatus;
use App\Filament\Support\RequestInfolist;
use App\Models\Resignation;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ResignationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                RequestInfolist::employee(),
                Section::make('Rincian resign')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('last_working_date')->label('Hari kerja terakhir')->date('l, d M Y'),
                        TextEntry::make('employee.join_date')->label('Mulai bekerja')->date('d M Y')->placeholder('-'),
                        TextEntry::make('applied_at')
                            ->label('Akun dinonaktifkan')
                            ->dateTime('d M Y H:i')
                            ->placeholder(fn (Resignation $record): string => $record->status === RequestStatus::Approved
                                ? 'Otomatis setelah hari kerja terakhir'
                                : '-'),
                        TextEntry::make('notice_warning')
                            ->hiddenLabel()
                            ->state(fn (Resignation $record): ?string => app(ResignationService::class)->noticeWarning($record))
                            ->visible(fn (Resignation $record): bool => $record->status === RequestStatus::Pending)
                            ->icon(Heroicon::OutlinedExclamationTriangle)
                            ->color('warning')
                            ->columnSpanFull(),
                    ]),
                RequestInfolist::reason('Alasan resign'),
                RequestInfolist::timeline(),
            ]);
    }
}
