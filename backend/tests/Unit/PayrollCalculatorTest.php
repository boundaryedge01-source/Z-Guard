<?php

use App\Domain\Payroll\PayrollCalculator;
use App\Domain\Payroll\PayrollInput;
use App\Domain\Payroll\WorkCalendar;
use App\Enums\OvertimeDayType;
use App\Enums\PtkpStatus;
use App\Models\PayrollRateSet;
use Carbon\CarbonImmutable;
use Database\Seeders\PayrollDefaultsSeeder;

/**
 * Kasus emas perhitungan gaji. Angka dihitung manual dari tarif bawaan (BPJS, TER PP 58/2023, Pasal 17 UU HPP).
 */
function component(string $code, int $amount, array $overrides = []): array
{
    return [
        'code' => $code,
        'name' => $code,
        'type' => 'earning',
        'method' => 'fixed',
        'amount' => $amount,
        'taxable' => true,
        'bpjs_base' => true,
        'overtime_base' => true,
        'sort' => 10,
        ...$overrides,
    ];
}

function payrollInput(array $overrides = []): PayrollInput
{
    return new PayrollInput(...[
        'month' => 3,
        'ptkp' => PtkpStatus::TK0,
        'components' => [component('GAPOK', 5000000)],
        'workingDays' => 26,
        'employedWorkingDays' => 26,
        'rates' => PayrollRateSet::DEFAULT_RATES,
        'terTable' => PayrollDefaultsSeeder::TER,
        ...$overrides,
    ]);
}

/**
 * Tanpa BPJS agar angka PPh mudah dibaca.
 */
function noBpjs(array $overrides = []): PayrollInput
{
    return payrollInput(['bpjsKesehatan' => false, 'bpjsKetenagakerjaan' => false, ...$overrides]);
}

it('menghitung gaji bulanan lengkap dengan BPJS dan PPh 21 TER', function () {
    $result = (new PayrollCalculator)->calculate(payrollInput([
        'components' => [
            component('GAPOK', 5000000),
            component('TUNJ_JABATAN', 1000000),
            component('UANG_MAKAN', 25000, ['method' => 'daily', 'bpjs_base' => false, 'overtime_base' => false]),
        ],
        'daysPresent' => 22,
    ]));

    expect($result->gross)->toBe(6550000)
        ->and($result->amountOf('UANG_MAKAN'))->toBe(550000)
        ->and($result->amountOf('BPJS_KES'))->toBe(60000)
        ->and($result->amountOf('BPJS_JHT'))->toBe(120000)
        ->and($result->amountOf('BPJS_JP'))->toBe(60000)
        ->and($result->bpjsCompany)->toBe(240000 + 222000 + 120000 + 14400 + 18000)
        // Bruto pajak = 6.550.000 + JKK 14.400 + JKM 18.000 + BPJS Kes perusahaan 240.000 → TER A 1,25%.
        ->and($result->taxBruto)->toBe(6822400)
        ->and($result->pph21)->toBe(85280)
        ->and($result->deductions)->toBe(325280)
        ->and($result->net)->toBe(6224720)
        ->and($result->details['ter_category'])->toBe('A');
});

it('membatasi dasar iuran BPJS Kesehatan dan Jaminan Pensiun', function () {
    $result = (new PayrollCalculator)->calculate(payrollInput(['components' => [component('GAPOK', 20000000)]]));

    expect($result->amountOf('BPJS_KES'))->toBe(120000)
        ->and($result->amountOf('PT_BPJS_KES'))->toBe(480000)
        ->and($result->amountOf('BPJS_JP'))->toBe(105474)
        ->and($result->amountOf('PT_BPJS_JP'))->toBe(210948)
        ->and($result->amountOf('BPJS_JHT'))->toBe(400000)
        ->and($result->amountOf('PT_BPJS_JHT'))->toBe(740000)
        ->and($result->amountOf('PT_BPJS_JKK'))->toBe(48000)
        ->and($result->amountOf('PT_BPJS_JKM'))->toBe(60000);
});

it('memakai kategori TER sesuai status PTKP', function (PtkpStatus $ptkp, string $category, int $tax) {
    $result = (new PayrollCalculator)->calculate(noBpjs(['ptkp' => $ptkp, 'components' => [component('GAPOK', 7000000)]]));

    expect($result->details['ter_category'])->toBe($category)
        ->and($result->taxBruto)->toBe(7000000)
        ->and($result->pph21)->toBe($tax);
})->with([
    'TK/0 kategori A 1,25%' => [PtkpStatus::TK0, 'A', 87500],
    'K/1 kategori B 0,75%' => [PtkpStatus::K1, 'B', 52500],
    'K/3 kategori C 0,5%' => [PtkpStatus::K3, 'C', 35000],
]);

it('tidak memotong PPh 21 di bawah lapisan pertama TER', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs(['components' => [component('GAPOK', 5400000)]]));

    expect($result->pph21)->toBe(0)->and($result->net)->toBe(5400000);
});

it('menghitung PPh 21 Desember dengan Pasal 17 setahun dikurangi TER yang sudah dipotong', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'month' => 12,
        'components' => [component('GAPOK', 10000000)],
        'isFinalMonth' => true,
        'ytd' => ['bruto' => 110000000, 'pph21' => 2200000, 'pension' => 0, 'months' => 11],
    ]));

    // Bruto 120 jt − biaya jabatan 6 jt − PTKP 54 jt = PKP 60 jt × 5% = 3 jt; sudah dipotong 2,2 jt.
    expect($result->details['annual'])->toMatchArray(['bruto' => 120000000, 'job_cost' => 6000000, 'pkp' => 60000000, 'annual_tax' => 3000000])
        ->and($result->pph21)->toBe(800000)
        ->and($result->net)->toBe(9200000);
});

it('mengembalikan kelebihan potong PPh 21 pada bulan terakhir pegawai yang keluar', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'month' => 6,
        'components' => [component('GAPOK', 10000000)],
        'isFinalMonth' => true,
        'ytd' => ['bruto' => 50000000, 'pph21' => 1000000, 'pension' => 0, 'months' => 5],
    ]));

    // Bruto 60 jt − biaya jabatan 3 jt (6 bulan) − PTKP 54 jt = PKP 3 jt × 5% = 150 rb; sudah dipotong 1 jt.
    expect($result->pph21)->toBe(-850000)
        ->and($result->net)->toBe(10850000);
});

it('memotong iuran pensiun pegawai dalam perhitungan setahun', function () {
    $result = (new PayrollCalculator)->calculate(payrollInput([
        'month' => 12,
        'bpjsKesehatan' => false,
        'components' => [component('GAPOK', 10000000)],
        'isFinalMonth' => true,
        'ytd' => ['bruto' => 110000000, 'pph21' => 0, 'pension' => 3300000, 'months' => 11],
    ]));

    // JHT 200 rb + JP 100 rb bulan ini; bruto pajak ditambah JKK 24 rb & JKM 30 rb.
    expect($result->details['annual'])->toMatchArray([
        'bruto' => 110000000 + 10054000,
        'pension' => 3600000,
        'neto' => 120054000 - 6000000 - 3600000,
        'pkp' => 56454000,
        'annual_tax' => 2822700,
    ]);
});

it('memprorata komponen tetap untuk pegawai yang masuk di tengah bulan', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'components' => [
            component('GAPOK', 5200000),
            component('UANG_MAKAN', 20000, ['method' => 'daily']),
        ],
        'employedWorkingDays' => 13,
        'daysPresent' => 13,
    ]));

    expect($result->amountOf('GAPOK'))->toBe(2600000)
        ->and($result->amountOf('UANG_MAKAN'))->toBe(260000)
        ->and($result->items[0]['quantity_label'])->toBe('prorata 13/26 hari kerja');
});

it('menghitung upah lembur hari kerja dan hari istirahat', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'components' => [component('GAPOK', 3460000)],
        'overtime' => [
            ['minutes' => 120, 'day_type' => OvertimeDayType::Workday],
            ['minutes' => 480, 'day_type' => OvertimeDayType::RestDay],
        ],
    ]));

    // Upah sejam = 3.460.000 / 173 = 20.000; (1,5 + 2) + (7 × 2 + 3) = 20,5 jam setara.
    expect($result->amountOf('LEMBUR'))->toBe(410000)
        ->and($result->gross)->toBe(3870000);
});

it('memotong gaji pokok untuk hari tidak hadir yang memotong gaji', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'components' => [component('GAPOK', 5200000)],
        'absentDays' => 2,
    ]));

    expect($result->amountOf('POT_ABSEN'))->toBe(400000)
        ->and($result->taxBruto)->toBe(4800000)
        ->and($result->net)->toBe(4800000);
});

it('memotong cicilan kasbon dan menunda yang tidak muat', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'components' => [component('GAPOK', 3000000)],
        'installments' => [
            ['id' => 1, 'amount' => 1000000, 'label' => 'cicilan 1/3'],
            ['id' => 2, 'amount' => 2500000, 'label' => 'cicilan 1/1'],
        ],
    ]));

    expect($result->paidInstallmentIds)->toBe([1])
        ->and($result->amountOf('KASBON'))->toBe(1000000)
        ->and($result->net)->toBe(2000000)
        ->and($result->warnings[0])->toContain('ditunda');
});

it('memberi peringatan saat gaji bersih minus', function () {
    $result = (new PayrollCalculator)->calculate(noBpjs([
        'components' => [component('GAPOK', 3000000)],
        'adjustments' => [['code' => 'POT_LAIN', 'name' => 'Potongan seragam', 'type' => 'deduction', 'amount' => 4000000, 'taxable' => false, 'sort' => 160]],
    ]));

    expect($result->net)->toBe(-1000000)
        ->and($result->warnings)->toContain('Gaji bersih minus. Periksa potongan dan penyesuaian pegawai ini.');
});

it('menghitung hari kerja tanpa hari Minggu dan libur resmi', function () {
    $from = CarbonImmutable::parse('2026-12-01');
    $to = CarbonImmutable::parse('2026-12-31');

    expect(WorkCalendar::workingDays($from, $to, 6))->toBe(27)
        ->and(WorkCalendar::workingDays($from, $to, 6, ['2026-12-25']))->toBe(26)
        ->and(WorkCalendar::workingDays($from, $to, 5))->toBe(23);
});
