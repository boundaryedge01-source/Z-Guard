<?php

namespace App\Filament\Support;

use App\Domain\Approvals\Approvable;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Bagian infolist yang sama untuk semua jenis pengajuan.
 */
class RequestInfolist
{
    public static function employee(): Section
    {
        return Section::make('Pemohon')
            ->columns(4)
            ->columnSpanFull()
            ->schema([
                TextEntry::make('employee.nip')->label('NIP'),
                TextEntry::make('employee.name')->label('Nama'),
                TextEntry::make('employee.position.name')->label('Jabatan')->placeholder('-'),
                TextEntry::make('employee.department.name')->label('Divisi')->placeholder('-'),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('created_at')->label('Diajukan')->dateTime('d M Y H:i'),
                TextEntry::make('submitter.name')
                    ->label('Diinput oleh')
                    ->placeholder('-')
                    ->visible(fn (Model $record): bool => $record->submitter?->employee_id !== $record->employee_id),
                TextEntry::make('decided_at')->label('Diputuskan')->dateTime('d M Y H:i')->placeholder('-'),
            ]);
    }

    public static function reason(string $label = 'Alasan'): Section
    {
        return Section::make($label)
            ->columnSpanFull()
            ->schema([
                TextEntry::make('reason')->hiddenLabel()->columnSpanFull(),
                TextEntry::make('attachment_path')
                    ->label('Lampiran')
                    ->state(fn (Model&Approvable $record): ?string => $record->attachment_path ? 'Buka lampiran' : null)
                    ->url(fn (Model&Approvable $record): ?string => $record->attachment_path
                        ? route('requests.attachment', [$record->requestType()->value, $record->getKey()])
                        : null, shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->color('primary')
                    ->placeholder('Tidak ada lampiran'),
            ]);
    }

    public static function timeline(): Section
    {
        return Section::make('Alur persetujuan')
            ->columnSpanFull()
            ->schema([
                RepeatableEntry::make('approvalSteps')
                    ->hiddenLabel()
                    ->columns(5)
                    ->schema([
                        TextEntry::make('label')
                            ->label('Tahap')
                            ->formatStateUsing(fn (string $state, Model $record): string => "{$record->sequence}. {$state}"),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('actor.name')
                            ->label('Oleh')
                            ->placeholder('-')
                            ->suffix(fn (Model $record): string => $record->is_override ? ' (override superadmin)' : ''),
                        TextEntry::make('acted_at')->label('Waktu')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('note')->label('Catatan')->placeholder('-'),
                    ]),
            ]);
    }
}
