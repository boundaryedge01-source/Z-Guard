<?php

namespace App\Domain\Ledger;

use App\Enums\AccountType;
use App\Enums\JournalState;
use App\Models\Account;
use App\Models\AccountBalance;
use App\Models\FiscalPeriod;
use App\Models\Journal;
use App\Models\JournalLine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Laporan keuangan dari ringkasan saldo (didekripsi dan dijumlah di PHP): buku besar, neraca saldo, laba rugi, neraca.
 */
class ReportBuilder
{
    /**
     * Total debit & kredit per akun untuk rentang bulan (tanggal di dalam bulan dianggap bulan penuh).
     *
     * @return array<int, array{debit: int, credit: int}>
     */
    public function accountTotals(?CarbonInterface $from, CarbonInterface $to, ?int $costCenterId = null): array
    {
        $periods = FiscalPeriod::query()
            ->whereRaw('(year * 100 + month) <= ?', [$to->year * 100 + $to->month])
            ->when($from !== null, fn (Builder $query) => $query->whereRaw('(year * 100 + month) >= ?', [$from->year * 100 + $from->month]))
            ->pluck('id');

        $totals = [];
        $balances = AccountBalance::query()
            ->whereIn('fiscal_period_id', $periods)
            ->when($costCenterId !== null, fn (Builder $query) => $query->where('cost_center_id', $costCenterId))
            ->get(['account_id', 'debit', 'credit']);

        foreach ($balances as $balance) {
            $totals[$balance->account_id] ??= ['debit' => 0, 'credit' => 0];
            $totals[$balance->account_id]['debit'] += (int) $balance->debit;
            $totals[$balance->account_id]['credit'] += (int) $balance->credit;
        }

        return $totals;
    }

    /**
     * Neraca saldo kumulatif sampai akhir bulan tertentu.
     *
     * @return array{rows: list<array{account: Account, debit: int, credit: int}>, debit: int, credit: int}
     */
    public function trialBalance(CarbonInterface $to, ?int $costCenterId = null): array
    {
        $totals = $this->accountTotals(null, $to, $costCenterId);
        $rows = [];
        $sumDebit = 0;
        $sumCredit = 0;

        foreach ($this->accounts(array_keys($totals)) as $account) {
            $net = $totals[$account->id]['debit'] - $totals[$account->id]['credit'];
            if ($net === 0) {
                continue;
            }
            $row = ['account' => $account, 'debit' => max(0, $net), 'credit' => max(0, -$net)];
            $rows[] = $row;
            $sumDebit += $row['debit'];
            $sumCredit += $row['credit'];
        }

        return ['rows' => $rows, 'debit' => $sumDebit, 'credit' => $sumCredit];
    }

    /**
     * Laba rugi untuk rentang bulan, opsional per pusat biaya.
     *
     * @return array{revenue: list<array{account: Account, amount: int}>, expense: list<array{account: Account, amount: int}>, total_revenue: int, total_expense: int, net: int}
     */
    public function profitAndLoss(CarbonInterface $from, CarbonInterface $to, ?int $costCenterId = null): array
    {
        $totals = $this->accountTotals($from, $to, $costCenterId);
        $revenue = [];
        $expense = [];

        foreach ($this->accounts(array_keys($totals)) as $account) {
            $amount = $this->balance($account, $totals[$account->id]);
            if ($amount === 0) {
                continue;
            }
            if ($account->type === AccountType::Revenue) {
                $revenue[] = ['account' => $account, 'amount' => $amount];
            } elseif ($account->type === AccountType::Expense) {
                $expense[] = ['account' => $account, 'amount' => $amount];
            }
        }

        $totalRevenue = array_sum(array_column($revenue, 'amount'));
        $totalExpense = array_sum(array_column($expense, 'amount'));

        return [
            'revenue' => $revenue,
            'expense' => $expense,
            'total_revenue' => $totalRevenue,
            'total_expense' => $totalExpense,
            'net' => $totalRevenue - $totalExpense,
        ];
    }

    /**
     * Neraca per akhir bulan. Laba rugi yang belum ditutup ke laba ditahan tampil sebagai "Laba tahun berjalan".
     *
     * @return array{asset: list<array{account: Account, amount: int}>, liability: list<array{account: Account, amount: int}>, equity: list<array{account: Account, amount: int}>, current_earnings: int, total_asset: int, total_liability_equity: int}
     */
    public function balanceSheet(CarbonInterface $to): array
    {
        $totals = $this->accountTotals(null, $to);
        $sections = ['asset' => [], 'liability' => [], 'equity' => []];
        $earnings = 0;

        foreach ($this->accounts(array_keys($totals)) as $account) {
            $total = $totals[$account->id];
            if ($account->type->isProfitAndLoss()) {
                $earnings += $total['credit'] - $total['debit'];

                continue;
            }

            // Akun lawan (akumulasi penyusutan) tampil negatif di kelompok asetnya.
            $amount = $account->type === AccountType::Asset
                ? $total['debit'] - $total['credit']
                : $total['credit'] - $total['debit'];
            if ($amount !== 0) {
                $sections[$account->type->value][] = ['account' => $account, 'amount' => $amount];
            }
        }

        $totalAsset = array_sum(array_column($sections['asset'], 'amount'));
        $totalLiabilityEquity = array_sum(array_column($sections['liability'], 'amount'))
            + array_sum(array_column($sections['equity'], 'amount'))
            + $earnings;

        return [
            ...$sections,
            'current_earnings' => $earnings,
            'total_asset' => $totalAsset,
            'total_liability_equity' => $totalLiabilityEquity,
        ];
    }

    /**
     * Buku besar satu akun: saldo awal, mutasi per baris jurnal, dan saldo berjalan.
     *
     * @return array{account: Account, opening: int, rows: list<array{date: CarbonImmutable, number: ?string, description: string, memo: ?string, debit: int, credit: int, balance: int}>, debit: int, credit: int, closing: int}
     */
    public function generalLedger(Account $account, CarbonInterface $from, CarbonInterface $to, ?int $costCenterId = null): array
    {
        $before = $this->accountTotals(null, CarbonImmutable::parse($from)->startOfMonth()->subDay(), $costCenterId)[$account->id] ?? ['debit' => 0, 'credit' => 0];
        $opening = $this->balance($account, $before);

        // Baris jurnal di bulan pertama sebelum tanggal awal ikut saldo awal.
        $lines = JournalLine::query()
            ->with('journal')
            ->where('account_id', $account->id)
            ->when($costCenterId !== null, fn (Builder $query) => $query->where('cost_center_id', $costCenterId))
            ->whereHas('journal', fn (Builder $journal) => $journal
                ->whereIn('state', [JournalState::Posted->value, JournalState::Void->value])
                ->whereBetween('date', [CarbonImmutable::parse($from)->startOfMonth()->toDateString(), CarbonImmutable::parse($to)->toDateString()]))
            ->get()
            ->sortBy(fn (JournalLine $line): string => $line->journal->date->toDateString().'|'.$line->journal->number)
            ->values();

        $rows = [];
        $balance = $opening;
        $sumDebit = 0;
        $sumCredit = 0;
        foreach ($lines as $line) {
            $amount = ['debit' => (int) $line->debit, 'credit' => (int) $line->credit];
            if ($line->journal->date->lt(CarbonImmutable::parse($from)->startOfDay())) {
                $opening += $this->balance($account, $amount);
                $balance = $opening;

                continue;
            }

            $balance += $this->balance($account, $amount);
            $sumDebit += $amount['debit'];
            $sumCredit += $amount['credit'];
            $rows[] = [
                'date' => $line->journal->date,
                'number' => $line->journal->number,
                'description' => $line->journal->description,
                'memo' => $line->memo,
                'debit' => $amount['debit'],
                'credit' => $amount['credit'],
                'balance' => $balance,
            ];
        }

        return ['account' => $account, 'opening' => $opening, 'rows' => $rows, 'debit' => $sumDebit, 'credit' => $sumCredit, 'closing' => $balance];
    }

    /**
     * Saldo sesuai sisi normal akun (positif = saldo normal).
     *
     * @param  array{debit: int, credit: int}  $total
     */
    public function balance(Account $account, array $total): int
    {
        return $account->isDebitNormal() ? $total['debit'] - $total['credit'] : $total['credit'] - $total['debit'];
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Account>
     */
    private function accounts(array $ids): Collection
    {
        return Account::query()->whereIn('id', $ids)->orderBy('code')->get();
    }

    /**
     * Jurnal yang masih menunggu persetujuan (untuk peringatan di laporan).
     */
    public function pendingJournalCount(): int
    {
        return Journal::query()->where('state', JournalState::Draft->value)->count();
    }
}
