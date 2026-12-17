<?php

use App\Domain\Assets\DepreciationCalculator;
use App\Enums\DepreciationMethod;
use Carbon\CarbonImmutable;

it('depreciates straight line and settles the rounding in the final month', function () {
    $calc = new DepreciationCalculator;
    $total = 0;
    $amounts = [];
    for ($month = 0; $month < 48; $month++) {
        $amount = $calc->monthly(DepreciationMethod::StraightLine, 10_000_000, 0, 48, $total, $month, 10_000_000);
        $amounts[] = $amount;
        $total += $amount;
    }

    expect($amounts[0])->toBe(208333)
        ->and($amounts[47])->toBe(10_000_000 - 208333 * 47)
        ->and($total)->toBe(10_000_000)
        // Sudah habis: bulan ke-49 tidak disusutkan lagi.
        ->and($calc->monthly(DepreciationMethod::StraightLine, 10_000_000, 0, 48, $total, 48, 0))->toBe(0);
});

it('stops at the residual value', function () {
    $calc = new DepreciationCalculator;
    $total = 0;
    for ($month = 0; $month < 60; $month++) {
        $total += $calc->monthly(DepreciationMethod::StraightLine, 12_000_000, 2_400_000, 48, $total, $month, 12_000_000);
    }

    expect($total)->toBe(9_600_000);
});

it('depreciates declining balance from the book value at the start of the year', function () {
    $calc = new DepreciationCalculator;

    // Masa manfaat 4 tahun: tarif tahunan 50% dari nilai buku awal tahun.
    expect($calc->monthly(DepreciationMethod::Declining, 12_000_000, 0, 48, 0, 0, 12_000_000))->toBe(500000)
        ->and($calc->monthly(DepreciationMethod::Declining, 12_000_000, 0, 48, 6_000_000, 12, 6_000_000))->toBe(250000)
        // Bulan terakhir menghabiskan sisa nilai buku.
        ->and($calc->monthly(DepreciationMethod::Declining, 12_000_000, 0, 48, 11_000_000, 47, 1_500_000))->toBe(1_000_000)
        ->and($calc->monthly(DepreciationMethod::None, 12_000_000, 0, 0, 0, 0, 12_000_000))->toBe(0);
});

it('counts the acquisition month as the first month', function () {
    expect(DepreciationCalculator::monthNumber(CarbonImmutable::parse('2027-01-28'), '2027-01'))->toBe(1)
        ->and(DepreciationCalculator::monthNumber(CarbonImmutable::parse('2027-01-28'), '2027-03'))->toBe(3);
});
