<?php

namespace App\Filament\Resources\TerRates;

use App\Enums\Module;
use App\Filament\Resources\TerRates\Pages\ManageTerRates;
use App\Models\TerRate;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class TerRateResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Payroll->enabled() && parent::canAccess();
    }

    protected static ?string $model = TerRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'ter-rates';

    protected static ?string $modelLabel = 'lapisan TER';

    protected static ?string $pluralModelLabel = 'Tabel TER PPh 21';

    public const CATEGORIES = [
        'A' => 'A (TK/0, TK/1, K/0)',
        'B' => 'B (TK/2, TK/3, K/1, K/2)',
        'C' => 'C (K/3)',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category')->label('Kategori')->options(self::CATEGORIES)->required(),
                TextInput::make('max_income')
                    ->label('Penghasilan bruto sebulan sampai dengan')
                    ->integer()
                    ->prefix('Rp')
                    ->placeholder('Kosong = lapisan teratas'),
                TextInput::make('rate')->label('Tarif')->numeric()->step(0.01)->minValue(0)->maxValue(100)->suffix('%')->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->orderBy('category')->orderByRaw('max_income is null')->orderBy('max_income'))
            ->columns([
                TextColumn::make('category')->label('Kategori')->badge(),
                TextColumn::make('max_income')
                    ->label('Bruto sebulan s.d.')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state))
                    ->placeholder('Di atasnya'),
                TextColumn::make('rate')->label('Tarif')->suffix('%'),
            ])
            ->filters([
                SelectFilter::make('category')->label('Kategori')->options(self::CATEGORIES)->default('A'),
            ])
            ->paginated([50, 100])
            ->defaultPaginationPageOption(50)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTerRates::route('/'),
        ];
    }
}
