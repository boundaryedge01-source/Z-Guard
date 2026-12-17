<?php

namespace App\Console\Commands;

use App\Domain\Assets\DepreciationService;
use App\Domain\Ledger\LedgerException;
use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:depreciate {period? : Bulan TTTT-BB, bawaan bulan lalu}')]
#[Description('Posting jurnal penyusutan aset satu bulan (jalankan per tenant; terjadwal tiap tanggal 1 untuk bulan sebelumnya).')]
class DepreciateAssetsCommand extends Command
{
    public function handle(DepreciationService $depreciation): int
    {
        if (Account::query()->doesntExist()) {
            $this->line('Bagan akun belum ada, penyusutan dilewati.');

            return self::SUCCESS;
        }

        $period = $this->argument('period') ?? CarbonImmutable::today()->subMonthNoOverflow()->format('Y-m');

        try {
            $journal = $depreciation->run($period);
        } catch (LedgerException $exception) {
            $this->warn($exception->getMessage());

            return self::SUCCESS;
        }

        $this->info($journal === null
            ? "Tidak ada aset yang perlu disusutkan untuk {$period}."
            : "Penyusutan {$period} diposting: {$journal->number}.");

        return self::SUCCESS;
    }
}
