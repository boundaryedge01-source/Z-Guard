<?php

namespace App\Filament\Resources\Loans\Schemas;

use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use App\Models\Setting;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LoanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pengajuan kasbon')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        RequestForm::employee(),
                        TextInput::make('amount')
                            ->label('Nominal')
                            ->prefix('Rp')
                            ->integer()
                            ->minValue(50000)
                            ->required(),
                        TextInput::make('tenor_months')
                            ->label('Lama cicilan')
                            ->suffix('bulan')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(fn (): int => (int) Setting::get('payroll.loan_max_tenor', 12))
                            ->default(1)
                            ->required()
                            ->helperText('Cicilan dipotong dari gaji mulai bulan berikutnya setelah disetujui.'),
                        RequestForm::reason('Keperluan kasbon'),
                        RequestForm::attachment(RequestType::Loan, 'Opsional, misalnya surat pernyataan. Foto atau PDF, maksimal 5 MB.'),
                    ]),
            ]);
    }
}
