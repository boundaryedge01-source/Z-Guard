<?php

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Postings\PayrollPosting;
use App\Domain\Ledger\ReportBuilder;
use App\Domain\Payroll\LoanService;
use App\Domain\Payroll\PayrollRunner;
use App\Domain\Payroll\PayrollService;
use App\Enums\FiscalPeriodStatus;
use App\Enums\JournalState;
use App\Enums\RequestStatus;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\FiscalPeriod;
use App\Models\Journal;
use App\Models\Loan;
use App\Models\OpeningBalance;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Crypto\EncryptedColumns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function cashToRevenue(int $amount, string $date = '2027-01-10'): JournalEntry
{
    return JournalEntry::make(CarbonImmutable::parse($date), 'Pendapatan jasa')
        ->debit(Account::system(Account::BANK), $amount)
        ->credit(Account::system(Account::SERVICE_REVENUE), $amount, CostCenter::general());
}

function releasedPayroll(object $org): PayrollPeriod
{
    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period, $org->payroll);
    $run = app(PayrollService::class)->submit($period, $org->payroll);
    app(ApprovalService::class)->approve($run, $org->hr);
    app(ApprovalService::class)->approve($run, $org->director);
    app(PayrollService::class)->release($period->refresh(), $org->payroll);

    return $period->refresh();
}

beforeEach(function () {
    $this->travelTo('2027-01-15 09:00:00');
    Notification::fake();
});

it('posts balanced journals with gap-free numbers and refuses unbalanced ones', function () {
    $org = makeFinanceOrg();
    $ledger = app(LedgerService::class);

    $first = $ledger->post(cashToRevenue(1_000_000), $org->finance);
    $second = $ledger->post(cashToRevenue(2_500_000), $org->finance);

    expect($first->number)->toBe('JU-2027-000001')
        ->and($second->number)->toBe('JU-2027-000002')
        ->and($first->state)->toBe(JournalState::Posted);

    $unbalanced = JournalEntry::make(CarbonImmutable::parse('2027-01-10'), 'Salah')
        ->debit(Account::system(Account::BANK), 100)
        ->credit(Account::system(Account::SERVICE_REVENUE), 90);
    expect(fn () => $ledger->post($unbalanced))->toThrow(LedgerException::class, 'Jurnal tidak seimbang');

    $header = Account::query()->where('code', '1000')->firstOrFail();
    $toHeader = JournalEntry::make(CarbonImmutable::parse('2027-01-10'), 'Ke akun induk')
        ->debit($header, 100)
        ->credit(Account::system(Account::SERVICE_REVENUE), 100);
    expect(fn () => $ledger->post($toHeader))->toThrow(LedgerException::class, 'tidak bisa diposting');

    // Nomor tidak loncat walau ada jurnal yang ditolak validasi.
    expect($ledger->post(cashToRevenue(10))->number)->toBe('JU-2027-000003');

    // Nominal dan keterangan terenkripsi di database.
    $raw = DB::table('journal_lines')->where('journal_id', $first->id)->first();
    expect(is_numeric($raw->debit))->toBeFalse()
        ->and(DB::table('journals')->where('id', $first->id)->value('description'))->not->toContain('Pendapatan');
});

it('refuses posting into a closed period and voids with a reversal journal', function () {
    $org = makeFinanceOrg();
    $ledger = app(LedgerService::class);
    $journal = $ledger->post(cashToRevenue(1_000_000)->source('test', 1), $org->finance);

    // Sumber yang sama tidak bisa dijurnal dua kali.
    expect(fn () => $ledger->post(cashToRevenue(1_000_000)->source('test', 1)))->toThrow(LedgerException::class, 'sudah dijurnal');

    $reversal = $ledger->void($journal, 'Salah input', $org->finance);
    expect($journal->refresh()->state)->toBe(JournalState::Void)
        ->and($reversal->reversal_of_id)->toBe($journal->id)
        ->and($reversal->lines->firstWhere('account_id', accountId(Account::BANK))->credit)->toBe(1_000_000);

    $report = app(ReportBuilder::class)->trialBalance(CarbonImmutable::parse('2027-01-31'));
    expect($report['rows'])->toBe([]);

    // Setelah dibatalkan, sumbernya boleh dijurnal ulang.
    $ledger->post(cashToRevenue(900_000)->source('test', 1));

    $january = FiscalPeriod::query()->where('year', 2027)->where('month', 1)->firstOrFail();
    $ledger->closePeriod($january, $org->finance);
    expect($january->refresh()->status)->toBe(FiscalPeriodStatus::Closed)
        ->and(fn () => $ledger->post(cashToRevenue(1)))->toThrow(LedgerException::class, 'sudah ditutup')
        ->and(fn () => $ledger->reopenPeriod($january, $org->finance))->toThrow(LedgerException::class, 'superadmin');
});

it('submits manual journals for approval by finance then director', function () {
    $org = makeFinanceOrg();
    $ledger = app(LedgerService::class);

    $journal = $ledger->submitManual(CarbonImmutable::parse('2027-01-12'), 'Tagihan jasa pengamanan PT Klien', [
        ['account_id' => accountId(Account::TRADE_RECEIVABLE), 'debit' => 15_000_000],
        ['account_id' => accountId(Account::SERVICE_REVENUE), 'credit' => 15_000_000, 'cost_center_id' => CostCenter::general()->id],
    ], $org->finance);

    expect($journal->state)->toBe(JournalState::Draft)
        ->and($journal->number)->toBeNull()
        ->and($journal->approvalSteps()->count())->toBe(2)
        // Pembuat jurnal tidak boleh menyetujui jurnalnya sendiri.
        ->and(fn () => app(ApprovalService::class)->approve($journal, $org->finance))->toThrow(ApprovalException::class);

    $otherFinance = makePanelUser(User::ROLE_FINANCE);
    app(ApprovalService::class)->approve($journal, $otherFinance);
    expect($journal->refresh()->state)->toBe(JournalState::Draft);

    app(ApprovalService::class)->approve($journal, $org->director);
    expect($journal->refresh()->state)->toBe(JournalState::Posted)
        ->and($journal->status)->toBe(RequestStatus::Approved)
        ->and($journal->number)->toBe('JU-2027-000001');

    expect(fn () => $ledger->submitManual(CarbonImmutable::parse('2027-01-12'), 'Tidak seimbang', [
        ['account_id' => accountId(Account::BANK), 'debit' => 100],
        ['account_id' => accountId(Account::SERVICE_REVENUE), 'credit' => 50],
    ], $org->finance))->toThrow(LedgerException::class, 'tidak seimbang');
});

it('posts the payroll journal per cost center when payslips are released', function () {
    $this->travelTo('2027-01-04 09:00:00');
    $org = makeFinanceOrg();
    $period = releasedPayroll($org);

    $journal = Journal::query()->where('source_key', PayrollPosting::key($period))->with('lines')->firstOrFail();
    $payslips = Payslip::query()->where('payroll_period_id', $period->id)->get();

    expect($journal->state)->toBe(JournalState::Posted)
        ->and($journal->date->toDateString())->toBe('2026-12-31')
        ->and($journal->totalDebit())->toBe($journal->totalCredit())
        ->and($journal->lines->where('account_id', accountId(Account::SALARY_PAYABLE))->sum('credit'))->toBe((int) $payslips->sum('net'))
        ->and($journal->lines->where('account_id', accountId(Account::PPH21_PAYABLE))->sum('credit'))->toBe((int) $payslips->sum('pph21'))
        ->and($journal->lines->where('account_id', accountId(Account::BPJS_PAYABLE))->sum('credit'))->toBe((int) $payslips->sum('bpjs_employee') + (int) $payslips->sum('bpjs_company'))
        ->and($journal->lines->where('account_id', accountId(Account::BPJS_EXPENSE))->sum('debit'))->toBe((int) $payslips->sum('bpjs_company'))
        // Beban gaji dibebankan ke pusat biaya klien area penugasan pegawai.
        ->and($journal->lines->where('account_id', accountId(Account::SALARY_EXPENSE))->pluck('cost_center_id')->filter()->isNotEmpty())->toBeTrue();

    // Idempoten: posting ulang mengembalikan jurnal yang sama.
    expect(app(PayrollPosting::class)->postPayroll($period)->id)->toBe($journal->id);

    $bank = Account::system(Account::BANK);
    app(PayrollPosting::class)->postSalaryPaid($period, $bank, CarbonImmutable::parse('2027-01-02'), $org->finance);
    app(PayrollPosting::class)->postRemittance($period, 'bpjs', $bank, CarbonImmutable::parse('2027-01-10'), $org->finance);
    expect(fn () => app(PayrollPosting::class)->postSalaryPaid($period, $bank, CarbonImmutable::parse('2027-01-02'), $org->finance))
        ->toThrow(LedgerException::class, 'sudah dijurnal');

    $report = app(ReportBuilder::class);
    $tb = $report->trialBalance(CarbonImmutable::parse('2027-01-31'));
    $balanceSheet = $report->balanceSheet(CarbonImmutable::parse('2027-01-31'));
    $pl = $report->profitAndLoss(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    expect($tb['debit'])->toBe($tb['credit'])
        ->and($balanceSheet['total_asset'])->toBe($balanceSheet['total_liability_equity'])
        ->and($pl['total_expense'])->toBe($journal->lines->whereIn('account_id', [accountId(Account::SALARY_EXPENSE), accountId(Account::BPJS_EXPENSE)])->sum('debit'))
        ->and($pl['net'])->toBe(-$pl['total_expense'])
        // Utang gaji sudah lunas setelah transfer.
        ->and(collect($tb['rows'])->firstWhere('account.system_key', Account::SALARY_PAYABLE))->toBeNull();

    $ledgerReport = $report->generalLedger($bank, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-31'));
    expect($ledgerReport['rows'])->toHaveCount(2)
        ->and($ledgerReport['closing'])->toBe(-$ledgerReport['credit']);

    // Periode Desember tidak bisa ditutup sebelum jurnal gaji ada; sekarang sudah ada.
    $december = FiscalPeriod::query()->where('year', 2026)->where('month', 12)->firstOrFail();
    expect(app(LedgerService::class)->closingBlockers($december))->toBe([]);
});

it('blocks closing a month whose released payroll has no journal', function () {
    $this->travelTo('2027-01-04 09:00:00');
    $org = makeFinanceOrg();
    $period = releasedPayroll($org);
    $journal = Journal::query()->where('source_key', PayrollPosting::key($period))->firstOrFail();
    app(LedgerService::class)->void($journal, 'Hitung ulang', $org->finance);

    $december = FiscalPeriod::query()->where('year', 2026)->where('month', 12)->firstOrFail();
    expect(fn () => app(LedgerService::class)->closePeriod($december, $org->finance))
        ->toThrow(LedgerException::class, 'jurnal gaji Desember 2026 belum diposting');
});

it('journals a loan disbursement to employee receivables', function () {
    $org = makeFinanceOrg();
    $loan = app(LoanService::class)->create($org->employee->employee, ['amount' => 1_200_000, 'tenor_months' => 3, 'reason' => 'Biaya sekolah'], null, $org->employee);
    app(ApprovalService::class)->approve($loan, $org->supervisor);
    app(ApprovalService::class)->approve($loan, $org->hr);

    $journal = app(PayrollPosting::class)->postLoanDisbursement($loan->refresh(), Account::system(Account::CASH), CarbonImmutable::parse('2027-01-15'), $org->finance);

    expect($journal->lines->firstWhere('account_id', accountId(Account::EMPLOYEE_RECEIVABLE))->debit)->toBe(1_200_000)
        ->and($journal->lines->firstWhere('account_id', accountId(Account::CASH))->credit)->toBe(1_200_000)
        ->and(fn () => app(PayrollPosting::class)->postLoanDisbursement(Loan::query()->findOrFail($loan->id), Account::system(Account::CASH), CarbonImmutable::parse('2027-01-15'), $org->finance))
        ->toThrow(LedgerException::class, 'sudah dijurnal');
});

it('posts balanced opening balances and closes the year into retained earnings', function () {
    $org = makeFinanceOrg();
    $ledger = app(LedgerService::class);

    OpeningBalance::query()->create(['year' => 2027, 'account_id' => accountId(Account::BANK), 'debit' => 50_000_000, 'credit' => 0]);
    OpeningBalance::query()->create(['year' => 2027, 'account_id' => Account::query()->where('code', '3101')->value('id'), 'debit' => 0, 'credit' => 40_000_000]);
    expect(fn () => $ledger->postOpeningBalances(2027, $org->finance))->toThrow(LedgerException::class, 'belum seimbang');

    OpeningBalance::query()->create(['year' => 2027, 'account_id' => accountId(Account::RETAINED_EARNINGS), 'debit' => 0, 'credit' => 10_000_000]);
    $opening = $ledger->postOpeningBalances(2027, $org->finance);
    expect($opening->date->toDateString())->toBe('2027-01-01')
        ->and(fn () => $ledger->postOpeningBalances(2027, $org->finance))->toThrow(LedgerException::class, 'sudah dijurnal');

    $ledger->post(cashToRevenue(8_000_000));
    $this->travelTo('2027-12-31 12:00:00');
    $close = $ledger->closeYear(2027, $org->superadmin ?? makePanelUser(User::ROLE_SUPERADMIN));

    $sheet = app(ReportBuilder::class)->balanceSheet(CarbonImmutable::parse('2027-12-31'));
    expect($close->lines->firstWhere('account_id', accountId(Account::RETAINED_EARNINGS))->credit)->toBe(8_000_000)
        ->and($sheet['current_earnings'])->toBe(0)
        ->and($sheet['total_asset'])->toBe(58_000_000)
        ->and($sheet['total_liability_equity'])->toBe(58_000_000);
});

it('keeps the audit chain intact and registers ledger columns for key rotation', function () {
    $org = makeFinanceOrg();
    app(LedgerService::class)->post(cashToRevenue(1_000_000), $org->finance);

    $columns = EncryptedColumns::tenant();
    expect($columns['journal_lines']['columns'])->toContain('debit', 'credit', 'memo')
        ->and($columns['account_balances']['columns'])->toContain('debit')
        ->and($columns['expenditures']['columns'])->toContain('amount', 'items')
        ->and($columns['assets']['columns'])->toContain('cost')
        ->and(app(AuditChainVerifier::class)->verify()->valid)->toBeTrue()
        ->and(json_encode(DB::table('audit_logs')->pluck('context')))->not->toContain('1000000');
});

it('hides own manual journals from the approval inbox', function () {
    $org = makeFinanceOrg();
    $other = makePanelUser(User::ROLE_FINANCE);
    app(LedgerService::class)->submitManual(CarbonImmutable::parse('2027-01-12'), 'Koreksi', [
        ['account_id' => accountId(Account::BANK), 'debit' => 100],
        ['account_id' => accountId(Account::CASH), 'credit' => 100],
    ], $org->finance);

    expect(app(ApprovalService::class)->pendingFor($org->finance)->count())->toBe(0)
        ->and(app(ApprovalService::class)->pendingFor($other)->count())->toBe(1);
});
