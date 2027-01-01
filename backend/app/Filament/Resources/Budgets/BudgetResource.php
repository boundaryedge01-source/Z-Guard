<?php

namespace App\Filament\Resources\Budgets;

use App\Domain\Assets\ExpenditureService;
use App\Enums\ExpenditureKind;
use App\Enums\Module;
use App\Filament\Resources\Budgets\Pages\ManageBudgets;
use App\Filament\Support\MoneyColumn;
use App\Models\Budget;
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
use Filament\Tables\Table;
use UnitEnum;

class BudgetResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Assets->enabled() && parent::canAccess();
    }

    protected static ?string $model = Budget::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Aset';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'budgets';

    protected static ?string $modelLabel = 'anggaran';

    protected static ?string $pluralModelLabel = 'Anggaran';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('department_id')->label('Divisi')->relationship('department', 'name')->preload()->required(),
                TextInput::make('year')->label('Tahun')->integer()->default((int) now()->year)->required(),
                Select::make('kind')->label('Jenis')->options(ExpenditureKind::options())->required(),
                TextInput::make('amount')->label('Anggaran')->integer()->minValue(0)->prefix('Rp')->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('department.name')->label('Divisi'),
                TextColumn::make('year')->label('Tahun')->sortable(),
                TextColumn::make('kind')->label('Jenis')->badge(),
                MoneyColumn::make('amount', 'Anggaran'),
                TextColumn::make('remaining')->label('Sisa')->alignEnd()
                    ->state(function (Budget $record): string {
                        $status = app(ExpenditureService::class)->budgetStatus($record->department_id, $record->year, $record->kind);

                        return $status === null ? '-' : Money::format($status['remaining']);
                    })
                    ->color(fn (string $state): ?string => str_contains($state, '-') ? 'danger' : null),
            ])
            ->defaultSort('year', 'desc')
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateDescription('Anggaran hanya untuk peringatan: pengajuan yang melebihi anggaran tetap bisa diajukan, dengan catatan untuk approver.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBudgets::route('/'),
        ];
    }
}
