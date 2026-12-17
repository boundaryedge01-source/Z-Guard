<?php

namespace App\Domain\Assets;

use App\Enums\DepreciationMethod;
use Carbon\CarbonImmutable;

/**
 * Penyusutan bulanan. Penyusutan dimulai pada bulan perolehan (dihitung satu bulan penuh) dan berhenti di nilai sisa.
 *
 *  - Garis lurus  : (harga perolehan − nilai sisa) / masa manfaat; bulan terakhir menghabiskan sisa pembulatan.
 *  - Saldo menurun: tarif tahunan 2 × (12 / masa manfaat) dari nilai buku awal tahun, dibagi 12;
 *                   bulan terakhir masa manfaat menghabiskan sisa nilai buku sampai nilai sisa.
 */
class DepreciationCalculator
{
    /**
     * @param  int  $accumulated  akumulasi penyusutan sebelum bulan ini
     * @param  int  $monthsDone  jumlah bulan yang sudah disusutkan
     * @param  int  $bookValueAtYearStart  nilai buku awal tahun berjalan (atau harga perolehan bila diperoleh tahun ini)
     */
    public function monthly(
        DepreciationMethod $method,
        int $cost,
        int $residual,
        int $lifeMonths,
        int $accumulated,
        int $monthsDone,
        int $bookValueAtYearStart,
    ): int {
        $depreciable = max(0, $cost - $residual);
        $remaining = $depreciable - $accumulated;
        if ($method === DepreciationMethod::None || $lifeMonths <= 0 || $remaining <= 0) {
            return 0;
        }

        if ($monthsDone + 1 >= $lifeMonths) {
            return $remaining;
        }

        $amount = match ($method) {
            DepreciationMethod::StraightLine => intdiv($depreciable, $lifeMonths),
            DepreciationMethod::Declining => (int) round(max(0, $bookValueAtYearStart - $residual) * (2 * 12 / $lifeMonths) / 12),
        };

        return max(0, min($amount, $remaining));
    }

    /**
     * Bulan ke berapa (1 = bulan perolehan) suatu periode bagi aset.
     */
    public static function monthNumber(CarbonImmutable $acquiredOn, string $period): int
    {
        $target = CarbonImmutable::createFromFormat('!Y-m', $period);

        return (int) $acquiredOn->startOfMonth()->diffInMonths($target) + 1;
    }
}
