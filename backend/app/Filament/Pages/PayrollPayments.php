<?php

namespace App\Filament\Pages;

use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\Postings\PayrollPosting;
use App\Enums\AccountType;
use App\Enums\Module;
use App\Enums\PayrollPeriodStatus;
use App\Enums\RequestStatus;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Models\Account;
use App\Models\Journal;
use App\Models\Loan;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use RuntimeException;
use UnitEnum;

/**
 * Sisi Keuangan dari penggajian: jurnal beban gaji, transfer gaji, setoran BPJS & PPh 21, dan pencairan kasbon.
 * Hanya total per periode yang tampil; rincian gaji per pegawai tetap di menu Penggajian.
 */
class PayrollPayments extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Pembayaran Gaji & Kasbon';

    protected static ?string $title = 'Pembayaran Gaji & Kasbon';

    protected static ?string $slug = 'payroll-payments';

    public static function canAccess(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Payroll->enabled() || ! Module::Finance->enabled()) {
            return false;
        }

        /** @var User|null $user */
        $user = auth()->user();

        return (bool) $user?->is_active && $user->can('finance.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $journal = fn (string $key): ?string => Journal::query()->where('source_key', $key)->value('number');
        $status = fn (?string $number): string => $number ?? 'Belum';
        $color = fn (string $state): string => $state === 'Belum' ? 'warning' : 'success';

        return $table
            ->query(PayrollPeriod::query()->whereIn('status', [PayrollPeriodStatus::Released->value, PayrollPeriodStatus::Locked->value]))
            ->columns([
                TextColumn::make('label')->label('Periode gaji')->state(fn (PayrollPeriod $record): string => $record->label()),
                TextColumn::make('net')->label('Total transfer')->alignEnd()
                    ->state(fn (PayrollPeriod $record): string => Money::format((int) $record->payslips()->get(['net'])->sum('net'))),
                TextColumn::make('journal')->label('Jurnal gaji')->badge()->color($color)
                    ->state(fn (PayrollPeriod $record): string => $status($journal(PayrollPosting::key($record)))),
                TextColumn::make('paid')->label('Gaji dibayar')->badge()->color($color)
                    ->state(fn (PayrollPeriod $record): string => $status($journal(Journal::SOURCE_SALARY_PAID.':'.$record->id))),
                TextColumn::make('bpjs')->label('Setor BPJS')->badge()->color($color)
                    ->state(fn (PayrollPeriod $record): string => $status($journal(PayrollPosting::remittanceKey($record, 'bpjs')))),
                TextColumn::make('pph21')->label('Setor PPh 21')->badge()->color($color)
                    ->state(fn (PayrollPeriod $record): string => $status($journal(PayrollPosting::remittanceKey($record, 'pph21')))),
            ])
            ->defaultSort(fn ($query) => $query->orderByDesc('year')->orderByDesc('month'))
            ->recordActions([
                Action::make('post')
                    ->label('Posting jurnal')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->visible(fn (PayrollPeriod $record): bool => $this->canManage() && $journal(PayrollPosting::key($record)) === null)
                    ->requiresConfirmation()
                    ->action(fn (PayrollPeriod $record, Action $action) => $this->run($action, fn () => app(PayrollPosting::class)->postPayroll($record, $this->user()), 'Jurnal gaji diposting')),
                Action::make('paid')
                    ->label('Tandai dibayar')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (PayrollPeriod $record): bool => $this->canManage() && $journal(PayrollPosting::key($record)) !== null
                        && $journal(Journal::SOURCE_SALARY_PAID.':'.$record->id) === null)
                    ->modalDescription('Gaji bersih sudah ditransfer ke pegawai: Dr Utang Gaji / Cr kas-bank.')
                    ->schema($this->paymentFields())
                    ->action(fn (PayrollPeriod $record, array $data, Action $action) => $this->run($action, fn () => app(PayrollPosting::class)
                        ->postSalaryPaid($record, Account::query()->findOrFail($data['account_id']), CarbonImmutable::parse($data['date']), $this->user()), 'Pembayaran gaji dijurnal')),
                ...array_map(fn (string $kind): Action => Action::make('remit_'.$kind)
                    ->label('Setor '.($kind === 'bpjs' ? 'BPJS' : 'PPh 21'))
                    ->icon(Heroicon::OutlinedBuildingLibrary)
                    ->color('gray')
                    ->visible(fn (PayrollPeriod $record): bool => $this->canManage() && $journal(PayrollPosting::key($record)) !== null
                        && $journal(PayrollPosting::remittanceKey($record, $kind)) === null)
                    ->schema($this->paymentFields())
                    ->action(fn (PayrollPeriod $record, array $data, Action $action) => $this->run($action, fn () => app(PayrollPosting::class)
                        ->postRemittance($record, $kind, Account::query()->findOrFail($data['account_id']), CarbonImmutable::parse($data['date']), $this->user()), 'Setoran dijurnal')), ['bpjs', 'pph21']),
            ])
            ->emptyStateHeading('Belum ada gaji yang dirilis')
            ->emptyStateDescription('Periode gaji muncul di sini setelah slip dirilis oleh Admin Payroll.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('disburse_loan')
                ->label('Cairkan kasbon')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => $this->canManage())
                ->modalDescription('Kasbon yang sudah disetujui dibayarkan ke pegawai: Dr Piutang Karyawan / Cr kas-bank.')
                ->schema([
                    Select::make('loan_id')
                        ->label('Kasbon disetujui')
                        ->options(fn (): array => Loan::query()
                            ->with('employee')
                            ->where('status', RequestStatus::Approved->value)
                            ->whereNotIn('id', Journal::query()->where('source_type', Journal::SOURCE_LOAN)->whereNotNull('source_key')->select('source_id'))
                            ->latest('decided_at')
                            ->get()
                            ->mapWithKeys(fn (Loan $loan): array => [$loan->id => ($loan->employee?->name ?? '-').' — '.Money::format($loan->amount)])
                            ->all())
                        ->searchable()
                        ->required(),
                    ...$this->paymentFields(),
                ])
                ->action(fn (array $data, Action $action) => $this->run($action, fn () => app(PayrollPosting::class)
                    ->postLoanDisbursement(Loan::query()->findOrFail($data['loan_id']), Account::query()->findOrFail($data['account_id']), CarbonImmutable::parse($data['date']), $this->user()), 'Pencairan kasbon dijurnal')),
        ];
    }

    /**
     * @return list<Field>
     */
    private function paymentFields(): array
    {
        return [
            Select::make('account_id')
                ->label('Dari akun')
                ->options(fn (): array => Account::postableOptions(AccountType::Asset))
                ->default(fn (): ?int => Account::query()->where('system_key', Account::BANK)->value('id'))
                ->searchable()
                ->required(),
            DatePicker::make('date')->label('Tanggal')->default(now())->required()->native(false),
        ];
    }

    /**
     * @param  Closure(): mixed  $callback
     */
    private function run(Action $action, Closure $callback, string $success): void
    {
        try {
            $callback();
        } catch (LedgerException|RuntimeException $exception) {
            Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->persistent()->send();
            $action->halt();

            return;
        }

        Notification::make()->title($success)->success()->send();
    }

    private function canManage(): bool
    {
        return $this->user()->can('finance.manage');
    }

    private function user(): User
    {
        return FiscalPeriodResource::user();
    }
}
