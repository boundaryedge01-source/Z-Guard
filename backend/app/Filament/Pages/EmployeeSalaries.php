<?php

namespace App\Filament\Pages;

use App\Domain\Audit\AuditedExport;
use App\Domain\Audit\AuditLogger;
use App\Domain\Payroll\SalaryStructure;
use App\Enums\Module;
use App\Enums\PtkpStatus;
use App\Exports\SalariesExport;
use App\Filament\Support\SalaryItemsRepeater;
use App\Imports\SalariesImport;
use App\Models\Employee;
use App\Models\EmployeeSalaryItem;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Status PTKP, kepesertaan BPJS, dan nominal gaji khusus per pegawai.
 */
class EmployeeSalaries extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Gaji Pegawai';

    protected static ?string $title = 'Gaji Pegawai';

    protected static ?string $slug = 'employee-salaries';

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

    /**
     * @return Builder<Employee>
     */
    private static function query(): Builder
    {
        return Employee::query()
            ->where('is_active', true)
            ->with(['position.salaryItems.component', 'salaryItems.component', 'payrollProfile']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(self::query())
            ->columns([
                TextColumn::make('nip')->label('NIP')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable()
                    ->description(fn (Employee $record): ?string => $record->position?->name),
                TextColumn::make('payrollProfile.ptkp_status')->label('PTKP')->placeholder('TK/0 (belum diisi)')
                    ->formatStateUsing(fn (PtkpStatus $state): string => $state->value),
                IconColumn::make('bpjs')
                    ->label('BPJS Kes / TK')
                    ->state(fn (Employee $record): string => ($record->payrollProfile?->bpjs_kesehatan ?? true ? 'Y' : 'N').($record->payrollProfile?->bpjs_ketenagakerjaan ?? true ? 'Y' : 'N'))
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        'YY' => Heroicon::OutlinedCheckCircle,
                        'NN' => Heroicon::OutlinedXCircle,
                        default => Heroicon::OutlinedMinusCircle,
                    })
                    ->color(fn (string $state): string => $state === 'YY' ? 'success' : 'warning'),
                TextColumn::make('salary')
                    ->label('Gaji tetap sebulan')
                    ->state(fn (Employee $record): string => Money::format(self::monthlyFixed($record))),
                TextColumn::make('overrides')
                    ->label('Nominal khusus')
                    ->state(fn (Employee $record): string => SalaryStructure::summary($record->salaryItems))
                    ->wrap(),
                IconColumn::make('payrollProfile.payroll_active')
                    ->label('Digaji')
                    ->boolean()
                    ->default(true),
            ])
            ->filters([
                SelectFilter::make('position_id')->label('Jabatan')->relationship('position', 'name'),
                SelectFilter::make('department_id')->label('Divisi')->relationship('department', 'name'),
            ])
            ->defaultSort('nip')
            ->recordActions([
                Action::make('payroll')
                    ->label('Atur gaji')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => self::user()->can('payroll.manage'))
                    ->modalHeading(fn (Employee $record): string => 'Gaji '.$record->name)
                    ->modalDescription(fn (Employee $record): string => 'Bawaan jabatan '.($record->position?->name ?? '-').': '
                        .SalaryStructure::summary($record->position?->salaryItems ?? []))
                    ->fillForm(fn (Employee $record): array => [
                        'ptkp_status' => $record->payrollProfile?->ptkp_status->value ?? PtkpStatus::TK0->value,
                        'bpjs_kesehatan' => $record->payrollProfile?->bpjs_kesehatan ?? true,
                        'bpjs_ketenagakerjaan' => $record->payrollProfile?->bpjs_ketenagakerjaan ?? true,
                        'bpjs_jp' => $record->payrollProfile?->bpjs_jp ?? true,
                        'payroll_active' => $record->payrollProfile?->payroll_active ?? true,
                        'items' => $record->salaryItems->map(fn (EmployeeSalaryItem $item): array => [
                            'salary_component_id' => $item->salary_component_id,
                            'amount' => (int) $item->amount,
                        ])->values()->all(),
                    ])
                    ->schema([
                        Section::make('Pajak & BPJS')
                            ->columns(2)
                            ->schema([
                                Select::make('ptkp_status')->label('Status PTKP')->options(PtkpStatus::options())->required(),
                                Toggle::make('payroll_active')->label('Ikut penggajian')->inline(false),
                                Toggle::make('bpjs_kesehatan')->label('Peserta BPJS Kesehatan'),
                                Toggle::make('bpjs_ketenagakerjaan')->label('Peserta BPJS Ketenagakerjaan'),
                                Toggle::make('bpjs_jp')->label('Ikut Jaminan Pensiun')->helperText('Matikan untuk pegawai berusia di atas batas usia pensiun.'),
                            ]),
                        SalaryItemsRepeater::make('Nominal khusus pegawai ini', 'Menggantikan nominal bawaan jabatan untuk komponen yang sama.'),
                    ])
                    ->action(function (Employee $record, array $data): void {
                        $record->payrollProfile()->updateOrCreate([], [
                            'ptkp_status' => $data['ptkp_status'],
                            'bpjs_kesehatan' => $data['bpjs_kesehatan'],
                            'bpjs_ketenagakerjaan' => $data['bpjs_ketenagakerjaan'],
                            'bpjs_jp' => $data['bpjs_jp'],
                            'payroll_active' => $data['payroll_active'],
                        ]);
                        app(SalaryStructure::class)->sync($record, $data['items'] ?? []);
                        SalaryStructure::audit('salary.employee_updated', $record, count($data['items'] ?? []));
                        Notification::make()->title('Gaji pegawai disimpan')->success()->send();
                    }),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('import')
                    ->label('Import Excel')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn (): bool => self::user()->can('payroll.manage'))
                    ->modalDescription('Satu baris per NIP, satu kolom per kode komponen. Kolom kosong = tidak diubah, 0 = hapus nominal khusus (ikut bawaan jabatan).')
                    ->schema([
                        FileUpload::make('file')
                            ->label('File Excel (.xlsx)')
                            ->disk('local')
                            ->directory('imports')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-excel',
                                'text/csv',
                            ])
                            ->maxSize(config('zguard.max_upload_kb'))
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $import = new SalariesImport;
                        Excel::import($import, $data['file'], 'local');
                        Storage::disk('local')->delete($data['file']);
                        app(AuditLogger::class)->record('import.salaries', context: ['updated' => $import->updated, 'errors' => count($import->errors)]);

                        $notification = Notification::make()
                            ->title('Import gaji selesai')
                            ->body(sprintf('%d pegawai diperbarui.%s', $import->updated, $import->errors ? "\n\n".Str::limit(implode("\n", $import->errors), 1500) : ''))
                            ->persistent();
                        ($import->errors ? $notification->warning() : $notification->success())->send();
                    }),
                Action::make('export')
                    ->label('Export / template Excel')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (): BinaryFileResponse => AuditedExport::download(
                        new SalariesExport(self::query()->orderBy('nip')),
                        'gaji-pegawai-'.now()->format('Ymd-His').'.xlsx',
                        'gaji_pegawai',
                        self::query(),
                    )),
            ])
                ->label('Excel')
                ->icon(Heroicon::OutlinedTableCells)
                ->button()
                ->color('gray'),
        ];
    }

    /**
     * Total komponen pendapatan tetap per bulan (bawaan jabatan + nominal khusus).
     */
    private static function monthlyFixed(Employee $employee): int
    {
        $total = 0;
        $items = collect([...($employee->position?->salaryItems ?? []), ...$employee->salaryItems])
            ->keyBy('salary_component_id');
        foreach ($items as $item) {
            if ($item->component?->type->value === 'earning' && $item->component->method->value === 'fixed') {
                $total += (int) $item->amount;
            }
        }

        return $total;
    }

    private static function user(): ?User
    {
        /** @var User|null */
        return auth()->user();
    }
}
