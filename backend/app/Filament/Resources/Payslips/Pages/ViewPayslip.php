<?php

namespace App\Filament\Resources\Payslips\Pages;

use App\Domain\Payroll\PayrollException;
use App\Domain\Payroll\PayrollService;
use App\Enums\SalaryComponentType;
use App\Filament\Resources\PayrollPeriods\PayrollPeriodResource;
use App\Filament\Resources\Payslips\PayslipResource;
use App\Models\PayrollAdjustment;
use App\Models\Payslip;
use App\Models\SalaryComponent;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * @property Payslip $record
 */
class ViewPayslip extends ViewRecord
{
    protected static string $resource = PayslipResource::class;

    public function getBreadcrumbs(): array
    {
        return [
            PayrollPeriodResource::getUrl('index') => 'Periode Gaji',
            PayrollPeriodResource::getUrl('view', ['record' => $this->record->payroll_period_id]) => 'Gaji '.$this->record->period->label(),
            'Slip',
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        $lines = fn (SalaryComponentType $type, string $title): Section => Section::make($title)
            ->compact()
            ->schema([
                RepeatableEntry::make('items_'.$type->value)
                    ->hiddenLabel()
                    ->state(fn (Payslip $record): array => $record->items->where('type', $type)->values()->all())
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->hiddenLabel()->weight('medium'),
                        TextEntry::make('quantity_label')->hiddenLabel()->color('gray')->placeholder(''),
                        TextEntry::make('amount')->hiddenLabel()->alignEnd()
                            ->formatStateUsing(fn (int $state): string => Money::format($state)),
                    ])
                    ->placeholder('Tidak ada'),
            ]);

        return $schema->components([
            Section::make()
                ->columns(4)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('employee.nip')->label('NIP'),
                    TextEntry::make('employee.name')->label('Nama'),
                    TextEntry::make('position')->label('Jabatan')
                        ->state(fn (Payslip $record): ?string => $record->snapshot['employee']['position'] ?? $record->employee?->position?->name)
                        ->placeholder('-'),
                    TextEntry::make('period.status')->label('Status periode')->badge(),
                    TextEntry::make('ptkp')->label('Status PTKP')->state(fn (Payslip $record): ?string => $record->snapshot['ptkp_status'] ?? null),
                    TextEntry::make('days')->label('Hari kerja / hadir / tidak hadir')
                        ->state(fn (Payslip $record): string => sprintf(
                            '%s / %s / %s',
                            $record->snapshot['working_days'] ?? '-',
                            $record->snapshot['days_present'] ?? '-',
                            $record->snapshot['absent_days'] ?? 0,
                        )),
                    TextEntry::make('tax')->label('Metode PPh 21')
                        ->state(fn (Payslip $record): string => ($record->snapshot['tax_method'] ?? 'ter') === 'pasal17'
                            ? 'Pasal 17 setahun (bulan terakhir)'
                            : sprintf('TER kategori %s, %s%%', $record->snapshot['ter_category'] ?? '-', str_replace('.', ',', (string) ($record->snapshot['ter_rate'] ?? 0)))),
                    TextEntry::make('tax_bruto')->label('Bruto PPh 21')->formatStateUsing(fn (int $state): string => Money::format($state)),
                    TextEntry::make('warnings')
                        ->label('Perlu diperiksa')
                        ->state(fn (Payslip $record): ?string => implode("\n", $record->warnings()) ?: null)
                        ->icon(Heroicon::OutlinedExclamationTriangle)
                        ->color('warning')
                        ->visible(fn (Payslip $record): bool => $record->warnings() !== [])
                        ->columnSpanFull(),
                ]),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    $lines(SalaryComponentType::Earning, 'Pendapatan'),
                    $lines(SalaryComponentType::Deduction, 'Potongan'),
                ]),
            Section::make()
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('gross')->label('Total pendapatan')->formatStateUsing(fn (int $state): string => Money::format($state)),
                    TextEntry::make('deductions')->label('Total potongan')->formatStateUsing(fn (int $state): string => Money::format($state)),
                    TextEntry::make('net')->label('Gaji diterima')->weight('bold')->size('lg')->formatStateUsing(fn (int $state): string => Money::format($state)),
                ]),
            $lines(SalaryComponentType::Company, 'Iuran ditanggung perusahaan')->columnSpanFull()->collapsed(),
            Section::make('Annualisasi PPh 21')
                ->columns(4)
                ->columnSpanFull()
                ->collapsed()
                ->visible(fn (Payslip $record): bool => isset($record->snapshot['annual']))
                ->schema(collect([
                    'bruto' => 'Bruto setahun', 'job_cost' => 'Biaya jabatan', 'pension' => 'Iuran JHT + JP', 'neto' => 'Neto',
                    'ptkp' => 'PTKP', 'pkp' => 'PKP', 'annual_tax' => 'PPh 21 setahun', 'withheld' => 'Sudah dipotong',
                ])->map(fn (string $label, string $key): TextEntry => TextEntry::make("annual_{$key}")
                    ->label($label)
                    ->state(fn (Payslip $record): string => Money::format((int) ($record->snapshot['annual'][$key] ?? 0))))->values()->all()),
            Section::make('Penyesuaian manual')
                ->columnSpanFull()
                ->visible(fn (): bool => $this->adjustments()->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('adjustments')
                        ->hiddenLabel()
                        ->state(fn (): array => $this->adjustments()->all())
                        ->columns(4)
                        ->schema([
                            TextEntry::make('component.name')->label('Komponen'),
                            TextEntry::make('amount')->label('Nominal')->formatStateUsing(fn (int $state): string => Money::format($state)),
                            TextEntry::make('reason')->label('Alasan'),
                            TextEntry::make('creator.name')->label('Oleh')->placeholder('-')
                                ->suffix(fn (PayrollAdjustment $record): string => ', '.$record->created_at->format('d M Y H:i')),
                        ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Unduh PDF')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->url(fn (): string => route('payslips.pdf', $this->record), shouldOpenInNewTab: true),
            Action::make('adjust')
                ->label('Tambah penyesuaian')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->visible(fn (): bool => $this->canAdjust())
                ->modalDescription('Contoh: rapel, bonus, potongan seragam. Gaji periode ini langsung dihitung ulang.')
                ->schema([
                    Select::make('salary_component_id')
                        ->label('Komponen')
                        ->options(fn (): array => SalaryComponent::query()->adjustable()->get()
                            ->mapWithKeys(fn (SalaryComponent $component): array => [$component->id => $component->name.' ('.$component->type->label().')'])
                            ->all())
                        ->required(),
                    TextInput::make('amount')->label('Nominal')->prefix('Rp')->integer()->minValue(1)->required(),
                    Textarea::make('reason')->label('Alasan')->required()->rows(2)->maxLength(500),
                ])
                ->action(function (array $data, Action $action): void {
                    $this->guard($action, fn () => app(PayrollService::class)->adjust(
                        $this->record->period,
                        $this->record->employee,
                        SalaryComponent::query()->findOrFail($data['salary_component_id']),
                        (int) $data['amount'],
                        $data['reason'],
                        $this->user(),
                    ));
                    Notification::make()->title('Penyesuaian disimpan dan gaji dihitung ulang')->success()->send();
                }),
            Action::make('removeAdjustment')
                ->label('Hapus penyesuaian')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => $this->canAdjust() && $this->adjustments()->isNotEmpty())
                ->schema([
                    Select::make('adjustment_id')
                        ->label('Penyesuaian')
                        ->options(fn (): array => $this->adjustments()
                            ->mapWithKeys(fn (PayrollAdjustment $adjustment): array => [
                                $adjustment->id => $adjustment->component->name.' '.Money::format((int) $adjustment->amount).' – '.$adjustment->reason,
                            ])->all())
                        ->required(),
                ])
                ->action(function (array $data, Action $action): void {
                    $adjustment = $this->adjustments()->firstWhere('id', (int) $data['adjustment_id']);
                    if ($adjustment !== null) {
                        $this->guard($action, fn () => app(PayrollService::class)->removeAdjustment($adjustment, $this->user()));
                    }
                    Notification::make()->title('Penyesuaian dihapus dan gaji dihitung ulang')->success()->send();
                }),
        ];
    }

    /**
     * @return Collection<int, PayrollAdjustment>
     */
    private function adjustments(): Collection
    {
        return PayrollAdjustment::query()
            ->with(['component', 'creator'])
            ->where('payroll_period_id', $this->record->payroll_period_id)
            ->where('employee_id', $this->record->employee_id)
            ->latest()
            ->get();
    }

    private function canAdjust(): bool
    {
        return $this->user()->can('payroll.manage') && $this->record->period->status->isEditable();
    }

    private function guard(Action $action, \Closure $callback): void
    {
        try {
            $callback();
        } catch (PayrollException $exception) {
            Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->send();
            $action->halt();
        }

        // Slip dibuat ulang saat dihitung ulang; arahkan ke slip terbaru pegawai ini.
        $fresh = Payslip::query()
            ->where('payroll_period_id', $this->record->payroll_period_id)
            ->where('employee_id', $this->record->employee_id)
            ->first();
        $this->redirect($fresh ? PayslipResource::getUrl('view', ['record' => $fresh]) : PayrollPeriodResource::getUrl('view', ['record' => $this->record->payroll_period_id]));
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
