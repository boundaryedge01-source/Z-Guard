<?php

namespace App\Filament\Pages;

use App\Domain\Payroll\SalaryStructure;
use App\Enums\Module;
use App\Filament\Support\SalaryItemsRepeater;
use App\Models\Position;
use App\Models\PositionSalaryItem;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Nominal gaji bawaan setiap jabatan; berlaku untuk semua pegawai di jabatan itu kecuali diubah per pegawai.
 */
class PositionSalaries extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Gaji per Jabatan';

    protected static ?string $title = 'Gaji per Jabatan';

    protected static ?string $slug = 'position-salaries';

    public static function canAccess(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Payroll->enabled()) {
            return false;
        }

        return self::user()?->is_active && self::user()->can('payroll.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Position::query()->withCount('employees')->with('salaryItems.component'))
            ->columns([
                TextColumn::make('name')->label('Jabatan')->searchable()->sortable(),
                TextColumn::make('employees_count')->label('Pegawai')->sortable(),
                TextColumn::make('salary')
                    ->label('Komponen gaji bawaan')
                    ->state(fn (Position $record): string => SalaryStructure::summary($record->salaryItems->sortBy('component.sort')))
                    ->wrap(),
            ])
            ->defaultSort('level')
            ->recordActions([
                Action::make('salary')
                    ->label('Atur gaji')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => self::user()->can('payroll.manage'))
                    ->modalHeading(fn (Position $record): string => 'Gaji bawaan jabatan '.$record->name)
                    ->fillForm(fn (Position $record): array => [
                        'items' => $record->salaryItems->map(fn (PositionSalaryItem $item): array => [
                            'salary_component_id' => $item->salary_component_id,
                            'amount' => (int) $item->amount,
                        ])->values()->all(),
                    ])
                    ->schema([
                        SalaryItemsRepeater::make('Komponen', 'Berlaku untuk semua pegawai di jabatan ini, kecuali yang diatur khusus di Gaji Pegawai.'),
                    ])
                    ->action(function (Position $record, array $data): void {
                        app(SalaryStructure::class)->sync($record, $data['items'] ?? []);
                        SalaryStructure::audit('salary.position_updated', $record, count($data['items'] ?? []));
                        Notification::make()->title('Gaji jabatan disimpan')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Belum ada jabatan')
            ->emptyStateDescription('Tambahkan jabatan di Master Data terlebih dulu.');
    }

    private static function user(): ?User
    {
        /** @var User|null */
        return auth()->user();
    }
}
