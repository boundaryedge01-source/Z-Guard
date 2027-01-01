<?php

namespace App\Filament\Resources\SalaryComponents;

use App\Enums\Module;
use App\Enums\SalaryComponentMethod;
use App\Enums\SalaryComponentType;
use App\Filament\Resources\SalaryComponents\Pages\ManageSalaryComponents;
use App\Models\SalaryComponent;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SalaryComponentResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Payroll->enabled() && parent::canAccess();
    }

    protected static ?string $model = SalaryComponent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'salary-components';

    protected static ?string $modelLabel = 'komponen gaji';

    protected static ?string $pluralModelLabel = 'Komponen Gaji';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $isSystem = fn (?SalaryComponent $record): bool => (bool) $record?->is_system;

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label('Kode')
                    ->required()
                    ->maxLength(30)
                    ->alphaDash()
                    ->dehydrateStateUsing(fn (string $state): string => mb_strtoupper($state))
                    ->unique(ignoreRecord: true)
                    ->disabled($isSystem)
                    ->helperText('Huruf besar tanpa spasi, mis. TUNJ_SHIFT. Dipakai di impor Excel.'),
                TextInput::make('name')
                    ->label('Nama di slip')
                    ->required()
                    ->maxLength(255),
                Select::make('type')
                    ->label('Jenis')
                    ->options(SalaryComponentType::componentOptions())
                    ->required()
                    ->disabled($isSystem),
                Select::make('method')
                    ->label('Cara hitung')
                    ->options(SalaryComponentMethod::options())
                    ->default(SalaryComponentMethod::Fixed->value)
                    ->required()
                    ->disabled($isSystem),
                TextInput::make('sort')
                    ->label('Urutan di slip')
                    ->integer()
                    ->default(100),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->inline(false),
                Toggle::make('taxable')
                    ->label('Dihitung untuk PPh 21')
                    ->helperText('Pendapatan: menambah bruto pajak. Potongan: mengurangi bruto (mis. potongan tidak hadir).')
                    ->default(true),
                Toggle::make('bpjs_base')
                    ->label('Dasar iuran BPJS')
                    ->helperText('Untuk gaji pokok dan tunjangan tetap.'),
                Toggle::make('overtime_base')
                    ->label('Dasar upah lembur')
                    ->helperText('Upah sejam = total komponen ini ÷ 173.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->fontFamily('mono'),
                TextColumn::make('name')->label('Nama')->searchable()
                    ->description(fn (SalaryComponent $record): ?string => $record->isCalculated() ? 'Dihitung otomatis oleh sistem' : null),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('method')->label('Cara hitung'),
                IconColumn::make('taxable')->label('PPh 21')->boolean(),
                IconColumn::make('bpjs_base')->label('Dasar BPJS')->boolean(),
                IconColumn::make('overtime_base')->label('Dasar lembur')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->defaultSort('sort')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (SalaryComponent $record): bool => $record->is_system),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSalaryComponents::route('/'),
        ];
    }
}
