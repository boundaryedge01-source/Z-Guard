<?php

namespace App\Domain\Ledger\Postings;

use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Enums\PayrollPeriodStatus;
use App\Enums\RequestStatus;
use App\Enums\SalaryComponentType;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Journal;
use App\Models\Loan;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\Models\SalaryComponent;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Jurnal otomatis dari penggajian, dibaca dari slip yang sudah tersimpan (tidak menghitung ulang):
 *
 *   Dr Beban Gaji (pendapatan − potongan absen/telat), Dr Beban BPJS Perusahaan   — per pusat biaya pegawai
 *   Cr Utang Gaji (gaji bersih), Utang BPJS, Utang PPh 21, Piutang Karyawan (cicilan kasbon), Utang Potongan Lain
 */
class PayrollPosting
{
    /** Potongan yang mengurangi beban gaji (bukan titipan ke pihak lain). */
    private const EXPENSE_REDUCTIONS = [SalaryComponent::POT_ABSEN, SalaryComponent::POT_TELAT];

    private const BPJS_EMPLOYEE = [SalaryComponent::BPJS_KES, SalaryComponent::BPJS_JHT, SalaryComponent::BPJS_JP];

    public function __construct(private LedgerService $ledger) {}

    public static function key(PayrollPeriod $period): string
    {
        return Journal::SOURCE_PAYROLL.':'.$period->id;
    }

    public static function journalFor(string $sourceKey): ?Journal
    {
        return Journal::query()->where('source_key', $sourceKey)->first();
    }

    /**
     * Jurnal beban gaji periode yang sudah dirilis.
     *
     * @throws LedgerException
     */
    public function postPayroll(PayrollPeriod $period, ?User $actor = null): Journal
    {
        if (! in_array($period->status, [PayrollPeriodStatus::Released, PayrollPeriodStatus::Locked], true)) {
            throw new LedgerException('Jurnal gaji dibuat setelah slip dirilis.');
        }

        $existing = self::journalFor(self::key($period));
        if ($existing !== null) {
            return $existing;
        }

        $entry = JournalEntry::make($period->end_date, 'Beban gaji '.$period->label())
            ->source(Journal::SOURCE_PAYROLL, $period->id);
        $accounts = [
            'salary' => Account::system(Account::SALARY_EXPENSE),
            'bpjs_expense' => Account::system(Account::BPJS_EXPENSE),
            'salary_payable' => Account::system(Account::SALARY_PAYABLE),
            'bpjs_payable' => Account::system(Account::BPJS_PAYABLE),
            'pph21_payable' => Account::system(Account::PPH21_PAYABLE),
            'receivable' => Account::system(Account::EMPLOYEE_RECEIVABLE),
            'other_payable' => Account::system(Account::OTHER_PAYROLL_PAYABLE),
        ];

        $payslips = $period->payslips()->with(['items', 'employee' => fn ($query) => $query->withTrashed()->with('area.client', 'department')])->get();
        if ($payslips->isEmpty()) {
            throw new LedgerException('Periode '.$period->label().' tidak punya slip gaji.');
        }

        foreach ($payslips as $payslip) {
            /** @var Payslip $payslip */
            $costCenter = CostCenter::forEmployee($payslip->employee);
            $sum = fn (callable $filter): int => (int) $payslip->items->filter($filter)->sum('amount');

            $reductions = $sum(fn (PayslipItem $item): bool => in_array($item->code, self::EXPENSE_REDUCTIONS, true));
            $bpjsEmployee = $sum(fn (PayslipItem $item): bool => in_array($item->code, self::BPJS_EMPLOYEE, true));
            $bpjsCompany = $sum(fn (PayslipItem $item): bool => $item->type === SalaryComponentType::Company && str_starts_with($item->code, 'PT_BPJS'));
            $pph21 = $sum(fn (PayslipItem $item): bool => $item->code === SalaryComponent::PPH21);
            $kasbon = $sum(fn (PayslipItem $item): bool => $item->code === SalaryComponent::KASBON);
            $otherDeductions = (int) $payslip->deductions - $reductions - $bpjsEmployee - $pph21 - $kasbon;

            $entry->debit($accounts['salary'], (int) $payslip->gross - $reductions, $costCenter);
            $entry->debit($accounts['bpjs_expense'], $bpjsCompany, $costCenter);
            $entry->credit($accounts['salary_payable'], (int) $payslip->net);
            $entry->credit($accounts['bpjs_payable'], $bpjsEmployee + $bpjsCompany);
            $entry->credit($accounts['pph21_payable'], $pph21);
            $entry->credit($accounts['receivable'], $kasbon, $costCenter);
            $entry->credit($accounts['other_payable'], $otherDeductions);
        }

        return $this->ledger->post($entry, $actor);
    }

    /**
     * Gaji bersih sudah ditransfer: Dr Utang Gaji / Cr Kas/Bank.
     *
     * @throws LedgerException
     */
    public function postSalaryPaid(PayrollPeriod $period, Account $from, CarbonInterface $date, User $actor): Journal
    {
        $this->ensurePayrollJournal($period);
        $net = (int) $period->payslips()->get(['net'])->sum('net');

        return $this->ledger->post(
            JournalEntry::make($date, 'Pembayaran gaji '.$period->label())
                ->source(Journal::SOURCE_SALARY_PAID, $period->id)
                ->debit(Account::system(Account::SALARY_PAYABLE), $net)
                ->credit($from, $net),
            $actor,
        );
    }

    /**
     * Setoran BPJS (iuran pegawai + perusahaan) atau PPh 21 ke negara.
     *
     * @param  'bpjs'|'pph21'  $kind
     *
     * @throws LedgerException
     */
    public function postRemittance(PayrollPeriod $period, string $kind, Account $from, CarbonInterface $date, User $actor): Journal
    {
        $this->ensurePayrollJournal($period);
        $payslips = $period->payslips()->get(['bpjs_employee', 'bpjs_company', 'pph21']);

        [$amount, $payable, $label] = $kind === 'bpjs'
            ? [(int) $payslips->sum('bpjs_employee') + (int) $payslips->sum('bpjs_company'), Account::BPJS_PAYABLE, 'BPJS']
            : [(int) $payslips->sum('pph21'), Account::PPH21_PAYABLE, 'PPh 21'];

        if ($amount === 0) {
            throw new LedgerException("Tidak ada {$label} yang perlu disetor untuk ".$period->label().'.');
        }

        return $this->ledger->post(
            JournalEntry::make($date, "Setoran {$label} ".$period->label())
                ->source(Journal::SOURCE_REMITTANCE, $period->id, self::remittanceKey($period, $kind))
                ->debit(Account::system($payable), $amount)
                ->credit($from, $amount),
            $actor,
        );
    }

    public static function remittanceKey(PayrollPeriod $period, string $kind): string
    {
        return Journal::SOURCE_REMITTANCE.':'.$kind.':'.$period->id;
    }

    /**
     * Kasbon dicairkan ke pegawai: Dr Piutang Karyawan / Cr Kas/Bank.
     *
     * @throws LedgerException
     */
    public function postLoanDisbursement(Loan $loan, Account $from, CarbonInterface $date, User $actor): Journal
    {
        if ($loan->status !== RequestStatus::Approved) {
            throw new LedgerException('Kasbon hanya bisa dicairkan setelah disetujui.');
        }

        $loan->loadMissing(['employee' => fn ($query) => $query->withTrashed()->with('area.client', 'department')]);

        return $this->ledger->post(
            JournalEntry::make($date, sprintf('Pencairan kasbon %s (%s)', $loan->employee?->name ?? '-', Money::format($loan->amount)))
                ->source(Journal::SOURCE_LOAN, $loan->id)
                ->debit(Account::system(Account::EMPLOYEE_RECEIVABLE), (int) $loan->amount, CostCenter::forEmployee($loan->employee))
                ->credit($from, (int) $loan->amount),
            $actor,
        );
    }

    /**
     * @throws LedgerException
     */
    private function ensurePayrollJournal(PayrollPeriod $period): void
    {
        if (self::journalFor(self::key($period)) === null) {
            throw new LedgerException('Posting jurnal gaji '.$period->label().' terlebih dulu.');
        }
    }
}
