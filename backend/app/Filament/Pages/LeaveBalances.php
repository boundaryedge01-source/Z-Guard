<?php

namespace App\Filament\Pages;

use App\Domain\Leave\LeaveBalanceService;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Saldo cuti tahunan per pegawai: hak 12 hari setelah 12 bulan kerja, reset tiap 1 Januari,
 * tanpa carry over. HR bisa menambah/mengurangi saldo dengan catatan.
 */
class LeaveBalances extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Kepegawaian';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Saldo Cuti';

    protected static ?string $title = 'Saldo Cuti Tahunan';

    protected static ?string $slug = 'leave-balances';

    /**
     * Ringkasan per pegawai untuk baris tabel yang sedang tampil.
     *
     * @var array<int, array{year: int, entitlement: int, adjustment: int, used: int, pending: int, remaining: int, eligible_from: ?string}>
     */
    private array $summaries = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', LeaveBalance::class) ?? false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                /** @var User|null $user */
                $user = auth()->user();

                return Employee::query()
                    ->with('department')
                    ->where('is_active', true)
                    ->when($user?->isScopedToTeam(), fn (Builder $query) => $query->where('supervisor_id', $user->employee_id ?? 0));
            })
            ->columns([
                TextColumn::make('name')
                    ->label('Pegawai')
                    ->description(fn (Employee $record): string => $record->nip)
                    ->searchable(['name', 'nip'])
                    ->sortable(),
                TextColumn::make('department.name')
                    ->label('Divisi')
                    ->placeholder('-'),
                TextColumn::make('join_date')
                    ->label('Mulai kerja')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('entitlement')
                    ->label('Hak')
                    ->state(fn (Employee $record): int => $this->summary($record)['entitlement'])
                    ->description(fn (Employee $record): ?string => $this->eligibilityNote($record))
                    ->alignCenter(),
                TextColumn::make('adjustment')
                    ->label('Penyesuaian')
                    ->state(fn (Employee $record): string => sprintf('%+d', $this->summary($record)['adjustment']))
                    ->color(fn (Employee $record): string => $this->summary($record)['adjustment'] === 0 ? 'gray' : 'info')
                    ->alignCenter(),
                TextColumn::make('used')
                    ->label('Terpakai')
                    ->state(fn (Employee $record): int => $this->summary($record)['used'])
                    ->alignCenter(),
                TextColumn::make('pending')
                    ->label('Menunggu')
                    ->state(fn (Employee $record): int => $this->summary($record)['pending'])
                    ->color(fn (Employee $record): string => $this->summary($record)['pending'] > 0 ? 'warning' : 'gray')
                    ->alignCenter(),
                TextColumn::make('remaining')
                    ->label('Sisa')
                    ->state(fn (Employee $record): int => $this->summary($record)['remaining'])
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray')
                    ->alignCenter(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('year')
                    ->label('Tahun')
                    ->options(fn (): array => collect(range(now()->year + 1, now()->year - 2))->mapWithKeys(fn (int $year): array => [$year => (string) $year])->all())
                    ->default((string) now()->year)
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query): Builder => $query),
                SelectFilter::make('department_id')
                    ->label('Divisi')
                    ->relationship('department', 'name')
                    ->preload(),
            ])
            ->recordActions([
                Action::make('adjust')
                    ->label('Sesuaikan')
                    ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->color('gray')
                    ->visible(fn (): bool => auth()->user()?->can('create', LeaveBalance::class) ?? false)
                    ->modalHeading(fn (Employee $record): string => "Sesuaikan saldo cuti {$this->selectedYear()}: {$record->name}")
                    ->modalDescription('Angka positif menambah saldo (mis. kompensasi), negatif mengurangi (mis. cuti bersama). Mengganti penyesuaian sebelumnya.')
                    ->fillForm(fn (Employee $record): array => [
                        'adjustment_days' => $this->summary($record)['adjustment'],
                        'note' => LeaveBalance::query()->where('employee_id', $record->id)->where('year', $this->selectedYear())->value('note'),
                    ])
                    ->schema([
                        TextInput::make('adjustment_days')
                            ->label('Penyesuaian (hari)')
                            ->integer()
                            ->required()
                            ->minValue(-365)
                            ->maxValue(365),
                        Textarea::make('note')
                            ->label('Catatan')
                            ->required()
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(function (Employee $record, array $data): void {
                        LeaveBalance::query()->updateOrCreate(
                            ['employee_id' => $record->id, 'year' => $this->selectedYear()],
                            ['adjustment_days' => (int) $data['adjustment_days'], 'note' => $data['note']],
                        );
                        unset($this->summaries[$record->id]);

                        Notification::make()->title('Saldo cuti disesuaikan')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Belum ada pegawai aktif');
    }

    public function selectedYear(): int
    {
        $year = (int) ($this->tableFilters['year']['value'] ?? 0);

        return $year > 0 ? $year : now()->year;
    }

    /**
     * @return array{year: int, entitlement: int, adjustment: int, used: int, pending: int, remaining: int, eligible_from: ?string}
     */
    private function summary(Employee $employee): array
    {
        $year = $this->selectedYear();
        if (($this->summaries[$employee->id]['year'] ?? null) !== $year) {
            $this->summaries[$employee->id] = app(LeaveBalanceService::class)->summary($employee, $year);
        }

        return $this->summaries[$employee->id];
    }

    private function eligibilityNote(Employee $employee): ?string
    {
        $eligibleFrom = $this->summary($employee)['eligible_from'];
        if ($eligibleFrom === null) {
            return null;
        }

        $date = now()->parse($eligibleFrom);

        return $date->year >= $this->selectedYear() ? 'Berhak mulai '.$date->translatedFormat('d M Y') : null;
    }
}
