<?php

namespace App\Filament\Resources\Loans\Schemas;

use App\Filament\Support\RequestInfolist;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LoanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                RequestInfolist::employee(),
                Section::make('Rincian kasbon')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('amount')->label('Nominal')->formatStateUsing(fn (int $state): string => Money::format($state)),
                        TextEntry::make('tenor_months')->label('Lama cicilan')->suffix(' bulan'),
                        TextEntry::make('outstanding')
                            ->label('Sisa belum dipotong')
                            ->state(fn (Loan $record): string => $record->installments->isEmpty() ? '-' : Money::format($record->outstanding())),
                    ]),
                Section::make('Jadwal cicilan')
                    ->columnSpanFull()
                    ->visible(fn (Loan $record): bool => $record->installments->isNotEmpty())
                    ->schema([
                        RepeatableEntry::make('installments')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('sequence')->label('Cicilan ke'),
                                TextEntry::make('period')
                                    ->label('Periode gaji')
                                    ->formatStateUsing(fn (string $state): string => CarbonImmutable::createFromFormat('Y-m', $state)->locale('id')->translatedFormat('F Y')),
                                TextEntry::make('amount')->label('Nominal')->formatStateUsing(fn (int $state): string => Money::format($state)),
                                TextEntry::make('paid_at')
                                    ->label('Status')
                                    ->state(fn (LoanInstallment $record): string => match (true) {
                                        $record->paid_at !== null => 'Terpotong '.$record->paid_at->format('d M Y'),
                                        $record->payslip_id !== null => 'Masuk hitungan gaji',
                                        default => 'Belum dipotong',
                                    })
                                    ->badge()
                                    ->color(fn (LoanInstallment $record): string => $record->paid_at ? 'success' : 'gray'),
                            ]),
                    ]),
                RequestInfolist::reason('Keperluan kasbon'),
                RequestInfolist::timeline(),
            ]);
    }
}
