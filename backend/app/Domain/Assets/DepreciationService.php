<?php

namespace App\Domain\Assets;

use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Enums\AssetStatus;
use App\Enums\DepreciationMethod;
use App\Models\Asset;
use App\Models\AssetDepreciation;
use App\Models\CostCenter;
use App\Models\Journal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Penyusutan bulanan semua aset aktif: satu jurnal per bulan dengan baris per pusat biaya.
 */
class DepreciationService
{
    public function __construct(
        private LedgerService $ledger,
        private DepreciationCalculator $calculator,
    ) {}

    public static function key(string $period): string
    {
        return Journal::SOURCE_DEPRECIATION.':'.$period;
    }

    /**
     * Jalankan penyusutan bulan "Y-m". Null bila tidak ada aset yang perlu disusutkan.
     *
     * @throws LedgerException
     */
    public function run(string $period, ?User $actor = null): ?Journal
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period);
        if ($month === null || $month->format('Y-m') !== $period) {
            throw new LedgerException('Format periode harus TTTT-BB, misalnya 2027-01.');
        }
        if ($month->gt(CarbonImmutable::today()->startOfMonth())) {
            throw new LedgerException('Penyusutan bulan yang belum berjalan tidak bisa diposting.');
        }
        if (Journal::query()->where('source_key', self::key($period))->exists()) {
            throw new LedgerException('Penyusutan '.$month->locale('id')->translatedFormat('F Y').' sudah diposting.');
        }

        $endOfMonth = $month->endOfMonth()->toDateString();
        $statuses = array_map(fn (AssetStatus $status): string => $status->value, array_filter(AssetStatus::cases(), fn (AssetStatus $status): bool => $status->isDepreciable()));
        $assets = Asset::query()
            ->with(['category', 'depreciations'])
            ->whereIn('status', $statuses)
            ->whereNotNull('acquired_on')
            ->where('acquired_on', '<=', $endOfMonth)
            ->get();

        $entry = JournalEntry::make($month->endOfMonth(), 'Penyusutan aset '.$month->locale('id')->translatedFormat('F Y'))
            ->source(Journal::SOURCE_DEPRECIATION, null, self::key($period));
        $amounts = [];
        $general = null;

        foreach ($assets as $asset) {
            /** @var Asset $asset */
            $category = $asset->category;
            if ($category->method === DepreciationMethod::None || $asset->depreciations->contains('period', $period)) {
                continue;
            }

            $previous = $asset->depreciations->filter(fn (AssetDepreciation $row): bool => $row->period < $period);
            $yearStart = $month->format('Y').'-01';
            $amount = $this->calculator->monthly(
                $category->method,
                (int) $asset->cost,
                (int) $asset->residual,
                $category->useful_life_months,
                (int) $previous->sum('amount'),
                $previous->count(),
                (int) $asset->cost - (int) $previous->filter(fn (AssetDepreciation $row): bool => $row->period < $yearStart)->sum('amount'),
            );
            if ($amount <= 0) {
                continue;
            }

            $costCenter = $asset->cost_center_id ?? ($general ??= CostCenter::general())->id;
            $entry->debit($category->expense_account_id, $amount, $costCenter);
            $entry->credit($category->accumulated_account_id, $amount);
            $amounts[$asset->id] = $amount;
        }

        if ($amounts === []) {
            return null;
        }

        return DB::transaction(function () use ($entry, $actor, $amounts, $period): Journal {
            $journal = $this->ledger->post($entry, $actor);
            foreach ($amounts as $assetId => $amount) {
                AssetDepreciation::query()->create([
                    'asset_id' => $assetId,
                    'period' => $period,
                    'amount' => $amount,
                    'journal_id' => $journal->id,
                ]);
            }

            return $journal;
        });
    }
}
