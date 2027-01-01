<?php

namespace App\Filament\Resources\PayrollRateSets;

use App\Enums\Module;
use App\Filament\Resources\PayrollRateSets\Pages\ManagePayrollRateSets;
use App\Models\PayrollRateSet;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PayrollRateSetResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Payroll->enabled() && parent::canAccess();
    }

    protected static ?string $model = PayrollRateSet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'payroll-rates';

    protected static ?string $modelLabel = 'tarif BPJS & pajak';

    protected static ?string $pluralModelLabel = 'Tarif BPJS & Pajak';

    public static function form(Schema $schema): Schema
    {
        $percent = fn (string $key, string $label): TextInput => TextInput::make("rates.{$key}")
            ->label($label)->numeric()->step(0.01)->minValue(0)->maxValue(100)->suffix('%')->required();
        $rupiah = fn (string $key, string $label): TextInput => TextInput::make("rates.{$key}")
            ->label($label)->integer()->minValue(0)->prefix('Rp')->required();

        return $schema
            ->components([
                Section::make('Berlaku')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        DatePicker::make('effective_from')
                            ->label('Berlaku mulai')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->helperText('Periode gaji memakai tarif terakhir yang berlaku sebelum akhir bulannya.'),
                        TextInput::make('note')->label('Catatan')->maxLength(255),
                    ]),
                Section::make('BPJS Kesehatan')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        $percent('bpjs_kes_employee', 'Iuran pegawai'),
                        $percent('bpjs_kes_company', 'Iuran perusahaan'),
                        $rupiah('bpjs_kes_cap', 'Batas atas upah'),
                    ]),
                Section::make('BPJS Ketenagakerjaan')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        $percent('jht_employee', 'JHT pegawai'),
                        $percent('jht_company', 'JHT perusahaan'),
                        $percent('jkk_company', 'JKK perusahaan')->helperText('Sesuai kelompok risiko: 0,24% s.d. 1,74%.'),
                        $percent('jp_employee', 'JP pegawai'),
                        $percent('jp_company', 'JP perusahaan'),
                        $rupiah('jp_cap', 'Batas atas upah JP'),
                        $percent('jkm_company', 'JKM perusahaan'),
                    ]),
                Section::make('PPh 21')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        $percent('biaya_jabatan_rate', 'Biaya jabatan'),
                        $rupiah('biaya_jabatan_monthly_cap', 'Maks. biaya jabatan / bulan'),
                        TextInput::make('rates.overtime_divisor')->label('Pembagi upah lembur')->integer()->minValue(1)->required(),
                        $rupiah('ptkp_base', 'PTKP pegawai'),
                        $rupiah('ptkp_married', 'Tambahan kawin'),
                        $rupiah('ptkp_dependent', 'Tambahan per tanggungan'),
                        Repeater::make('rates.pasal17')
                            ->label('Lapisan tarif Pasal 17 (PKP setahun)')
                            ->columns(2)
                            ->columnSpanFull()
                            ->reorderable(false)
                            ->schema([
                                TextInput::make('max')->label('Sampai dengan')->integer()->prefix('Rp')->placeholder('Kosong = tanpa batas'),
                                TextInput::make('rate')->label('Tarif')->numeric()->suffix('%')->required(),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('effective_from')->label('Berlaku mulai')->date('d M Y')->sortable(),
                TextColumn::make('rates.bpjs_kes_cap')->label('Batas BPJS Kes')->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                TextColumn::make('rates.jp_cap')->label('Batas JP')->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                TextColumn::make('rates.jkk_company')->label('JKK')->suffix('%'),
                TextColumn::make('note')->label('Catatan')->placeholder('-'),
            ])
            ->defaultSort('effective_from', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayrollRateSets::route('/'),
        ];
    }
}
