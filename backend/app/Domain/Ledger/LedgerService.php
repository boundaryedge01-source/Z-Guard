<?php

namespace App\Domain\Ledger;

use App\Domain\Approvals\ApprovalService;
use App\Domain\Audit\AuditLogger;
use App\Enums\AssetStatus;
use App\Enums\FiscalPeriodStatus;
use App\Enums\JournalState;
use App\Enums\PayrollPeriodStatus;
use App\Enums\RequestStatus;
use App\Models\Account;
use App\Models\AccountBalance;
use App\Models\Asset;
use App\Models\FiscalPeriod;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\OpeningBalance;
use App\Models\PayrollPeriod;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Buku besar: posting jurnal berimbang ke periode terbuka, penomoran tanpa celah, jurnal balik, dan tutup buku.
 * Jurnal yang sudah diposting tidak pernah diubah.
 */
class LedgerService
{
    public function __construct(
        private AuditLogger $audit,
        private ApprovalService $approvals,
    ) {}

    /**
     * Posting jurnal otomatis (gaji, penyusutan, realisasi, ...).
     *
     * @throws LedgerException
     */
    public function post(JournalEntry $entry, ?User $actor = null): Journal
    {
        $this->validateLines($entry->lines());
        $this->ensureSourceIsFree($entry->sourceKey());

        $journal = DB::transaction(function () use ($entry, $actor): Journal {
            $period = $this->openPeriodFor($entry->date);

            $journal = Journal::query()->create([
                'date' => $entry->date,
                'fiscal_period_id' => $period->id,
                'state' => JournalState::Draft,
                'source_type' => $entry->sourceType(),
                'source_id' => $entry->sourceId(),
                'source_key' => $entry->sourceKey(),
                'description' => $entry->description,
            ]);
            $this->writeLines($journal, $entry->lines());

            return $this->finalize($journal, $period, $actor);
        });

        $this->recordPosted($journal, $actor);

        return $journal;
    }

    /**
     * Simpan jurnal manual sebagai draf lalu ajukan ke alur approval "Jurnal Manual".
     *
     * @param  list<array{account_id: int, cost_center_id?: ?int, debit?: int|string|null, credit?: int|string|null, memo?: ?string}>  $lines
     *
     * @throws LedgerException
     */
    public function submitManual(CarbonInterface $date, string $description, array $lines, User $actor, ?string $attachmentPath = null): Journal
    {
        $entry = JournalEntry::make($date, $description)->source(Journal::SOURCE_MANUAL);
        foreach ($lines as $line) {
            $entry->debit((int) $line['account_id'], (int) ($line['debit'] ?? 0), $line['cost_center_id'] ?? null, $line['memo'] ?? null);
            $entry->credit((int) $line['account_id'], (int) ($line['credit'] ?? 0), $line['cost_center_id'] ?? null, $line['memo'] ?? null);
        }
        $this->validateLines($entry->lines());
        $this->openPeriodFor($entry->date);

        $journal = DB::transaction(function () use ($entry, $actor, $attachmentPath): Journal {
            $journal = Journal::query()->create([
                'date' => $entry->date,
                'state' => JournalState::Draft,
                'source_type' => Journal::SOURCE_MANUAL,
                'description' => $entry->description,
                'employee_id' => $actor->employee_id,
                'attachment_path' => $attachmentPath,
                'submitted_by' => $actor->id,
            ]);
            $journal->forceFill(['status' => RequestStatus::Pending])->save();
            $this->writeLines($journal, $entry->lines());

            return $journal;
        });

        $this->approvals->submit($journal);

        return $journal->refresh();
    }

    /**
     * Posting jurnal manual yang sudah disetujui penuh.
     *
     * @throws LedgerException
     */
    public function postDraft(Journal $journal, ?User $actor = null): Journal
    {
        if ($journal->state !== JournalState::Draft) {
            throw new LedgerException('Jurnal ini sudah '.mb_strtolower($journal->state->label()).'.');
        }

        $lines = $journal->lines()->get()->map(fn (JournalLine $line): array => [
            'account_id' => $line->account_id,
            'cost_center_id' => $line->cost_center_id,
            'debit' => (int) $line->debit,
            'credit' => (int) $line->credit,
            'memo' => $line->memo,
        ])->all();
        $this->validateLines($lines);

        $journal = DB::transaction(fn (): Journal => $this->finalize($journal, $this->openPeriodFor($journal->date), $actor));
        $this->recordPosted($journal, $actor);

        return $journal;
    }

    /**
     * Batalkan jurnal yang sudah diposting dengan jurnal balik. Sumbernya bisa dijurnal ulang setelah ini.
     *
     * @throws LedgerException
     */
    public function void(Journal $journal, string $reason, ?User $actor = null): Journal
    {
        if (! $journal->isPosted()) {
            throw new LedgerException('Hanya jurnal yang sudah diposting yang bisa dibatalkan.');
        }
        if ($journal->source_type === Journal::SOURCE_REVERSAL) {
            throw new LedgerException('Jurnal balik tidak bisa dibatalkan lagi.');
        }
        if (blank($reason)) {
            throw new LedgerException('Alasan pembatalan wajib diisi.');
        }

        // Jurnal balik memakai tanggal asli bila periodenya masih terbuka, selain itu tanggal hari ini.
        $date = $journal->period?->isOpen() ? $journal->date : CarbonImmutable::today();

        $reversal = DB::transaction(function () use ($journal, $reason, $actor, $date): Journal {
            $journal->forceFill([
                'state' => JournalState::Void,
                'voided_at' => now(),
                'void_reason' => $reason,
                'source_key' => null,
            ])->save();

            $period = $this->openPeriodFor($date);
            $reversal = Journal::query()->create([
                'date' => $date,
                'fiscal_period_id' => $period->id,
                'state' => JournalState::Draft,
                'source_type' => Journal::SOURCE_REVERSAL,
                'source_id' => $journal->id,
                'reversal_of_id' => $journal->id,
                'description' => 'Pembatalan '.$journal->number.': '.$reason,
            ]);
            $this->writeLines($reversal, $journal->lines()->get()->map(fn (JournalLine $line): array => [
                'account_id' => $line->account_id,
                'cost_center_id' => $line->cost_center_id,
                'debit' => (int) $line->credit,
                'credit' => (int) $line->debit,
                'memo' => $line->memo,
            ])->all());

            $reversal = $this->finalize($reversal, $period, $actor);
            if ($journal->fiscal_period_id !== null && $journal->fiscal_period_id !== $period->id) {
                $this->rebuildBalances(FiscalPeriod::query()->findOrFail($journal->fiscal_period_id));
            }

            return $reversal;
        });

        $this->audit->record('journal.voided', $journal, ['number' => $journal->number, 'reversal' => $reversal->number], $actor);

        return $reversal;
    }

    /**
     * Saldo awal tahun: harus berimbang, diposting sebagai jurnal tanggal 1 Januari.
     *
     * @throws LedgerException
     */
    public function postOpeningBalances(int $year, User $actor): Journal
    {
        $rows = OpeningBalance::query()->where('year', $year)->get();
        if ($rows->isEmpty()) {
            throw new LedgerException("Saldo awal tahun {$year} belum diisi.");
        }

        $entry = JournalEntry::make(CarbonImmutable::create($year, 1, 1), "Saldo awal tahun {$year}")
            ->source(Journal::SOURCE_OPENING, $year, 'opening:'.$year);
        foreach ($rows as $row) {
            $entry->debit($row->account_id, (int) $row->debit, $row->cost_center_id);
            $entry->credit($row->account_id, (int) $row->credit, $row->cost_center_id);
        }

        if ($entry->totalDebit() !== $entry->totalCredit()) {
            throw new LedgerException(sprintf(
                'Saldo awal belum seimbang: debit %s, kredit %s.',
                number_format($entry->totalDebit(), 0, ',', '.'),
                number_format($entry->totalCredit(), 0, ',', '.'),
            ));
        }

        return $this->post($entry, $actor);
    }

    /**
     * Tutup periode buku. Ditolak bila masih ada jurnal yang belum diposting di bulan itu.
     *
     * @throws LedgerException
     */
    public function closePeriod(FiscalPeriod $period, User $actor): void
    {
        if (! $period->isOpen()) {
            throw new LedgerException('Periode '.$period->label().' sudah ditutup.');
        }

        $problems = $this->closingBlockers($period);
        if ($problems !== []) {
            throw new LedgerException('Periode '.$period->label().' belum bisa ditutup: '.implode('; ', $problems).'.');
        }

        $period->update(['status' => FiscalPeriodStatus::Closed, 'closed_at' => now(), 'closed_by' => $actor->id]);
        $this->audit->record('fiscal_period.closed', $period, ['period' => $period->code()], $actor);
    }

    /**
     * Buka kembali periode yang sudah ditutup (hanya superadmin).
     *
     * @throws LedgerException
     */
    public function reopenPeriod(FiscalPeriod $period, User $actor): void
    {
        if (! $actor->hasRole(User::ROLE_SUPERADMIN)) {
            throw new LedgerException('Hanya superadmin yang bisa membuka kembali periode buku.');
        }
        if ($period->isOpen()) {
            return;
        }

        $period->update(['status' => FiscalPeriodStatus::Open, 'closed_at' => null, 'closed_by' => null]);
        $this->audit->record('fiscal_period.reopened', $period, ['period' => $period->code()], $actor);
    }

    /**
     * Hal yang harus diselesaikan sebelum periode ditutup.
     *
     * @return list<string>
     */
    public function closingBlockers(FiscalPeriod $period): array
    {
        $problems = [];

        $drafts = Journal::query()->where('state', JournalState::Draft->value)
            ->whereBetween('date', [$period->startDate()->toDateString(), $period->endDate()->toDateString()])
            ->count();
        if ($drafts > 0) {
            $problems[] = "{$drafts} jurnal manual masih menunggu persetujuan";
        }

        $payroll = PayrollPeriod::query()->where('year', $period->year)->where('month', $period->month)
            ->whereIn('status', [PayrollPeriodStatus::Released->value, PayrollPeriodStatus::Locked->value])
            ->first();
        if ($payroll !== null && ! Journal::query()->where('source_key', Journal::SOURCE_PAYROLL.':'.$payroll->id)->exists()) {
            $problems[] = 'jurnal gaji '.$payroll->label().' belum diposting';
        }

        $depreciable = Asset::query()
            ->whereIn('status', array_map(fn (AssetStatus $status): string => $status->value, array_filter(AssetStatus::cases(), fn (AssetStatus $status): bool => $status->isDepreciable())))
            ->whereNotNull('acquired_on')
            ->where('acquired_on', '<=', $period->endDate()->toDateString())
            ->exists();
        if ($depreciable && ! Journal::query()->where('source_key', Journal::SOURCE_DEPRECIATION.':'.$period->code())->exists()) {
            $problems[] = 'penyusutan '.$period->label().' belum dijalankan';
        }

        return $problems;
    }

    /**
     * Tutup tahun: saldo pendapatan & beban dipindah ke Laba Ditahan per 31 Desember.
     *
     * @throws LedgerException
     */
    public function closeYear(int $year, User $actor): Journal
    {
        $totals = app(ReportBuilder::class)->accountTotals(
            CarbonImmutable::create($year, 1, 1),
            CarbonImmutable::create($year, 12, 31),
        );

        $entry = JournalEntry::make(CarbonImmutable::create($year, 12, 31), "Tutup buku tahun {$year}")
            ->source(Journal::SOURCE_YEAR_CLOSE, $year, 'year_close:'.$year);
        $profit = 0;
        foreach (Account::query()->whereIn('id', array_keys($totals))->get() as $account) {
            if (! $account->type->isProfitAndLoss()) {
                continue;
            }
            $net = $totals[$account->id]['debit'] - $totals[$account->id]['credit'];
            // Nolkan akun: saldo debit dikredit, saldo kredit didebit.
            $entry->credit($account, $net);
            $profit -= $net;
        }

        if ($entry->lines() === []) {
            throw new LedgerException("Tidak ada saldo pendapatan/beban tahun {$year} untuk ditutup.");
        }
        $entry->credit(Account::system(Account::RETAINED_EARNINGS), $profit);

        return $this->post($entry, $actor);
    }

    /**
     * Bangun ulang ringkasan saldo satu periode dari baris jurnal yang diposting (termasuk yang sudah dibalik).
     */
    public function rebuildBalances(FiscalPeriod $period): void
    {
        $sums = [];
        $lines = JournalLine::query()
            ->whereIn('journal_id', Journal::query()
                ->where('fiscal_period_id', $period->id)
                ->whereIn('state', [JournalState::Posted->value, JournalState::Void->value])
                ->select('id'))
            ->get(['account_id', 'cost_center_id', 'debit', 'credit']);

        foreach ($lines as $line) {
            $key = $line->account_id.'|'.($line->cost_center_id ?? '');
            $sums[$key] ??= ['account_id' => $line->account_id, 'cost_center_id' => $line->cost_center_id, 'debit' => 0, 'credit' => 0];
            $sums[$key]['debit'] += (int) $line->debit;
            $sums[$key]['credit'] += (int) $line->credit;
        }

        AccountBalance::query()->where('fiscal_period_id', $period->id)->delete();
        foreach ($sums as $sum) {
            AccountBalance::query()->create([...$sum, 'fiscal_period_id' => $period->id]);
        }
    }

    /**
     * Periode buku untuk tanggal jurnal; dibuat otomatis bila belum ada, ditolak bila sudah ditutup.
     *
     * @throws LedgerException
     */
    public function openPeriodFor(CarbonInterface $date): FiscalPeriod
    {
        $period = FiscalPeriod::forDate($date);
        if (! $period->isOpen()) {
            throw new LedgerException('Periode buku '.$period->label().' sudah ditutup. Minta superadmin membukanya kembali atau pakai tanggal lain.');
        }

        return $period;
    }

    /**
     * @param  list<array{account_id: int, cost_center_id?: ?int, debit: int, credit: int, memo?: ?string}>  $lines
     *
     * @throws LedgerException
     */
    private function validateLines(array $lines): void
    {
        if (count($lines) < 2) {
            throw new LedgerException('Jurnal minimal berisi dua baris (debit dan kredit).');
        }

        $debit = array_sum(array_column($lines, 'debit'));
        $credit = array_sum(array_column($lines, 'credit'));
        if ($debit === 0) {
            throw new LedgerException('Nominal jurnal tidak boleh nol.');
        }
        if ($debit !== $credit) {
            throw new LedgerException(sprintf(
                'Jurnal tidak seimbang: debit %s, kredit %s.',
                number_format($debit, 0, ',', '.'),
                number_format($credit, 0, ',', '.'),
            ));
        }

        $accountIds = array_unique(array_column($lines, 'account_id'));
        $postable = Account::query()->whereIn('id', $accountIds)->postable()->pluck('id')->all();
        $invalid = array_diff($accountIds, $postable);
        if ($invalid !== []) {
            $names = Account::query()->whereIn('id', $invalid)->get()->map->label()->implode(', ');
            throw new LedgerException('Akun berikut tidak bisa diposting (akun induk atau nonaktif): '.($names !== '' ? $names : 'akun tidak dikenal').'.');
        }
    }

    /**
     * @throws LedgerException
     */
    private function ensureSourceIsFree(?string $sourceKey): void
    {
        if ($sourceKey === null) {
            return;
        }

        $existing = Journal::query()->where('source_key', $sourceKey)->value('number');
        if ($existing !== null) {
            throw new LedgerException("Transaksi ini sudah dijurnal ({$existing}). Batalkan jurnal itu dulu bila perlu dijurnal ulang.");
        }
    }

    /**
     * @param  list<array{account_id: int, cost_center_id?: ?int, debit: int, credit: int, memo?: ?string}>  $lines
     */
    private function writeLines(Journal $journal, array $lines): void
    {
        foreach (array_values($lines) as $index => $line) {
            $journal->lines()->create([
                'account_id' => $line['account_id'],
                'cost_center_id' => $line['cost_center_id'] ?? null,
                'debit' => (int) $line['debit'],
                'credit' => (int) $line['credit'],
                'memo' => $line['memo'] ?? null,
                'sort' => $index + 1,
            ]);
        }
    }

    /**
     * Beri nomor urut, tandai diposting, dan perbarui saldo periode. Dipanggil di dalam transaksi.
     */
    private function finalize(Journal $journal, FiscalPeriod $period, ?User $actor): Journal
    {
        $journal->forceFill([
            'number' => $this->nextNumber($journal->date->year),
            'fiscal_period_id' => $period->id,
            'state' => JournalState::Posted,
            'posted_at' => now(),
            'posted_by' => $actor?->id,
        ])->save();

        $this->rebuildBalances($period);

        return $journal;
    }

    /**
     * Nomor jurnal berikutnya per tahun, dikunci agar tidak ada nomor ganda atau loncat.
     */
    private function nextNumber(int $year): string
    {
        // Lewat query builder agar penghitung tidak memenuhi log audit; jurnalnya sendiri sudah tercatat.
        $key = 'journal_sequence_'.$year;
        $settings = DB::table((new Setting)->getTable());
        if (! (clone $settings)->where('key', $key)->exists()) {
            (clone $settings)->insert(['key' => $key, 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);
        }
        $current = (int) (clone $settings)->where('key', $key)->lockForUpdate()->value('value');
        $next = $current + 1;
        (clone $settings)->where('key', $key)->update(['value' => (string) $next, 'updated_at' => now()]);

        return sprintf('JU-%d-%06d', $year, $next);
    }

    private function recordPosted(Journal $journal, ?User $actor): void
    {
        $this->audit->record('journal.posted', $journal, [
            'number' => $journal->number,
            'source' => $journal->source_type,
            'lines' => $journal->lines()->count(),
        ], $actor);
    }
}
