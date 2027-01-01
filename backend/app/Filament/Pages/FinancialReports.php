<?php

namespace App\Filament\Pages;

use App\Domain\Audit\AuditedExport;
use App\Domain\Ledger\ReportBuilder;
use App\Enums\Module;
use App\Exports\ArrayReportExport;
use App\Filament\Support\MoneyColumn;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Laporan keuangan: buku besar, neraca saldo, laba rugi (per pusat biaya), dan neraca. Bisa diunduh sebagai Excel.
 */
class FinancialReports extends Page
{
    public const REPORTS = [
        'trial_balance' => 'Neraca Saldo',
        'profit_loss' => 'Laba Rugi',
        'balance_sheet' => 'Neraca',
        'general_ledger' => 'Buku Besar',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Laporan Keuangan';

    protected static ?string $title = 'Laporan Keuangan';

    protected static ?string $slug = 'financial-reports';

    protected string $view = 'filament.pages.financial-reports';

    public string $report = 'trial_balance';

    public string $from = '';

    public string $to = '';

    public ?string $costCenter = null;

    public ?string $account = null;

    public static function canAccess(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Finance->enabled()) {
            return false;
        }

        /** @var User|null $user */
        $user = auth()->user();

        return (bool) $user?->is_active && $user->can('finance.view');
    }

    public function mount(): void
    {
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->endOfMonth()->toDateString();
        $this->account = (string) (Account::query()->where('system_key', Account::BANK)->value('id') ?? '');
    }

    /**
     * @return array<int, string>
     */
    public function costCenterOptions(): array
    {
        return CostCenter::options();
    }

    /**
     * @return array<int, string>
     */
    public function accountOptions(): array
    {
        return Account::postableOptions();
    }

    /**
     * Data laporan terpilih dalam bentuk tabel: judul, kolom, baris, dan catatan.
     *
     * @return array{title: string, headings: list<string>, rows: list<array{cells: list<string>, bold?: bool}>, note: ?string}
     */
    public function reportData(): array
    {
        $builder = app(ReportBuilder::class);
        $from = CarbonImmutable::parse($this->from ?: now()->startOfYear());
        $to = CarbonImmutable::parse($this->to ?: now());
        $costCenter = filled($this->costCenter) ? (int) $this->costCenter : null;
        $money = fn (int $amount): string => MoneyColumn::plain($amount);
        $period = $from->format('d/m/Y').' – '.$to->format('d/m/Y');
        $pending = $builder->pendingJournalCount();
        $note = $pending > 0 ? "{$pending} jurnal manual masih menunggu persetujuan dan belum masuk laporan." : null;

        switch ($this->report) {
            case 'profit_loss':
                $data = $builder->profitAndLoss($from, $to, $costCenter);
                $rows = [['cells' => ['PENDAPATAN', ''], 'bold' => true]];
                foreach ($data['revenue'] as $row) {
                    $rows[] = ['cells' => [$row['account']->label(), $money($row['amount'])]];
                }
                $rows[] = ['cells' => ['Total pendapatan', $money($data['total_revenue'])], 'bold' => true];
                $rows[] = ['cells' => ['BEBAN', ''], 'bold' => true];
                foreach ($data['expense'] as $row) {
                    $rows[] = ['cells' => [$row['account']->label(), $money($row['amount'])]];
                }
                $rows[] = ['cells' => ['Total beban', $money($data['total_expense'])], 'bold' => true];
                $rows[] = ['cells' => [$data['net'] >= 0 ? 'LABA BERSIH' : 'RUGI BERSIH', MoneyColumn::plain($data['net'], false)], 'bold' => true];

                return ['title' => 'Laba Rugi '.$period.($costCenter ? ' — '.CostCenter::query()->find($costCenter)?->name : ''), 'headings' => ['Akun', 'Jumlah (Rp)'], 'rows' => $rows, 'note' => $note];

            case 'balance_sheet':
                $data = $builder->balanceSheet($to);
                $rows = [];
                foreach (['asset' => 'ASET', 'liability' => 'KEWAJIBAN', 'equity' => 'EKUITAS'] as $section => $heading) {
                    $rows[] = ['cells' => [$heading, ''], 'bold' => true];
                    foreach ($data[$section] as $row) {
                        $rows[] = ['cells' => [$row['account']->label(), MoneyColumn::plain($row['amount'], false)]];
                    }
                    if ($section === 'equity') {
                        $rows[] = ['cells' => ['Laba (rugi) belum ditutup', MoneyColumn::plain($data['current_earnings'], false)]];
                    }
                    if ($section === 'asset') {
                        $rows[] = ['cells' => ['Total aset', MoneyColumn::plain($data['total_asset'], false)], 'bold' => true];
                    }
                }
                $rows[] = ['cells' => ['Total kewajiban + ekuitas', MoneyColumn::plain($data['total_liability_equity'], false)], 'bold' => true];

                return ['title' => 'Neraca per '.$to->format('d/m/Y'), 'headings' => ['Akun', 'Jumlah (Rp)'], 'rows' => $rows, 'note' => $note];

            case 'general_ledger':
                $account = Account::query()->find($this->account);
                if ($account === null) {
                    return ['title' => 'Buku Besar', 'headings' => [], 'rows' => [], 'note' => 'Pilih akun.'];
                }
                $data = $builder->generalLedger($account, $from, $to, $costCenter);
                $rows = [['cells' => ['', '', 'Saldo awal', '', '', '', MoneyColumn::plain($data['opening'], false)], 'bold' => true]];
                foreach ($data['rows'] as $row) {
                    $rows[] = ['cells' => [$row['date']->format('d/m/Y'), (string) $row['number'], $row['description'], (string) $row['memo'], $money($row['debit']), $money($row['credit']), MoneyColumn::plain($row['balance'], false)]];
                }
                $rows[] = ['cells' => ['', '', 'Total / saldo akhir', '', $money($data['debit']), $money($data['credit']), MoneyColumn::plain($data['closing'], false)], 'bold' => true];

                return ['title' => 'Buku Besar '.$account->label().' '.$period, 'headings' => ['Tanggal', 'Nomor', 'Keterangan', 'Memo', 'Debit', 'Kredit', 'Saldo'], 'rows' => $rows, 'note' => $note];

            default:
                $data = $builder->trialBalance($to, $costCenter);
                $rows = [];
                foreach ($data['rows'] as $row) {
                    $rows[] = ['cells' => [$row['account']->code, $row['account']->name, $money($row['debit']), $money($row['credit'])]];
                }
                $rows[] = ['cells' => ['', 'TOTAL', MoneyColumn::plain($data['debit'], false), MoneyColumn::plain($data['credit'], false)], 'bold' => true];

                return ['title' => 'Neraca Saldo per '.$to->format('d/m/Y'), 'headings' => ['Kode', 'Akun', 'Debit (Rp)', 'Kredit (Rp)'], 'rows' => $rows,
                    'note' => trim(($data['debit'] === $data['credit'] ? '' : 'Neraca saldo tidak seimbang, hubungi admin sistem. ').($note ?? '')) ?: null];
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Unduh Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (): BinaryFileResponse {
                    $data = $this->reportData();

                    return AuditedExport::download(
                        new ArrayReportExport(self::REPORTS[$this->report] ?? 'Laporan', $data['headings'], array_map(fn (array $row): array => $row['cells'], $data['rows'])),
                        str_replace('_', '-', $this->report).'-'.now()->format('Ymd').'.xlsx',
                        'finance_'.$this->report,
                    );
                }),
        ];
    }
}
