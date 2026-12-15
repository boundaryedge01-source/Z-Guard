<?php

namespace Database\Seeders;

use App\Models\PayrollRateSet;
use App\Models\SalaryComponent;
use App\Models\TerRate;
use Illuminate\Database\Seeder;

/**
 * Komponen gaji bawaan, tarif BPJS/PPh 21, dan tabel TER PP 58/2023. Data yang sudah diubah HR tidak ditimpa.
 */
class PayrollDefaultsSeeder extends Seeder
{
    /**
     * Tabel TER bulanan PP 58/2023: [batas atas penghasilan bruto sebulan, tarif %]; null = lapisan teratas.
     *
     * @var array<string, list<array{0: ?int, 1: float}>>
     */
    public const TER = [
        'A' => [
            [5400000, 0], [5650000, 0.25], [5950000, 0.5], [6300000, 0.75], [6750000, 1], [7500000, 1.25],
            [8550000, 1.5], [9650000, 1.75], [10050000, 2], [10350000, 2.25], [10700000, 2.5], [11050000, 3],
            [11600000, 3.5], [12500000, 4], [13750000, 5], [15100000, 6], [16950000, 7], [19750000, 8],
            [24150000, 9], [26450000, 10], [28000000, 11], [30050000, 12], [32400000, 13], [35400000, 14],
            [39100000, 15], [43850000, 16], [47800000, 17], [51400000, 18], [56300000, 19], [62200000, 20],
            [68600000, 21], [77500000, 22], [89000000, 23], [103000000, 24], [125000000, 25], [157000000, 26],
            [206000000, 27], [337000000, 28], [454000000, 29], [550000000, 30], [695000000, 31], [910000000, 32],
            [1400000000, 33], [null, 34],
        ],
        'B' => [
            [6200000, 0], [6500000, 0.25], [6850000, 0.5], [7300000, 0.75], [9200000, 1], [10750000, 1.5],
            [11250000, 2], [11600000, 2.5], [12600000, 3], [13600000, 4], [14950000, 5], [16400000, 6],
            [18450000, 7], [21850000, 8], [26000000, 9], [27700000, 10], [29350000, 11], [31450000, 12],
            [33950000, 13], [37100000, 14], [41100000, 15], [45800000, 16], [49500000, 17], [53800000, 18],
            [58500000, 19], [64000000, 20], [71000000, 21], [80000000, 22], [93000000, 23], [109000000, 24],
            [129000000, 25], [163000000, 26], [211000000, 27], [374000000, 28], [459000000, 29], [555000000, 30],
            [704000000, 31], [957000000, 32], [1405000000, 33], [null, 34],
        ],
        'C' => [
            [6600000, 0], [6950000, 0.25], [7350000, 0.5], [7800000, 0.75], [8850000, 1], [9800000, 1.25],
            [10950000, 1.5], [11200000, 1.75], [12050000, 2], [12950000, 3], [14150000, 4], [15550000, 5],
            [17050000, 6], [19500000, 7], [22700000, 8], [26600000, 9], [28100000, 10], [30100000, 11],
            [32600000, 12], [35400000, 13], [38900000, 14], [43000000, 15], [47400000, 16], [51200000, 17],
            [55800000, 18], [60400000, 19], [66700000, 20], [74500000, 21], [83200000, 22], [95600000, 23],
            [110000000, 24], [134000000, 25], [169000000, 26], [221000000, 27], [390000000, 28], [463000000, 29],
            [561000000, 30], [709000000, 31], [965000000, 32], [1419000000, 33], [null, 34],
        ],
    ];

    /**
     * [kode, nama, jenis, metode, kena pajak/mengurangi bruto, dasar BPJS, dasar lembur, sistem, urutan]
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: bool, 6: bool, 7: bool, 8: int}>
     */
    public const COMPONENTS = [
        [SalaryComponent::GAPOK, 'Gaji Pokok', 'earning', 'fixed', true, true, true, true, 10],
        ['TUNJ_JABATAN', 'Tunjangan Jabatan', 'earning', 'fixed', true, true, true, false, 20],
        ['UANG_MAKAN', 'Uang Makan', 'earning', 'daily', true, false, false, false, 30],
        ['UANG_TRANSPORT', 'Uang Transport', 'earning', 'daily', true, false, false, false, 40],
        [SalaryComponent::LEMBUR, 'Upah Lembur', 'earning', 'fixed', true, false, false, true, 50],
        ['PENYESUAIAN', 'Penyesuaian / Rapel', 'earning', 'fixed', true, false, false, true, 60],
        [SalaryComponent::POT_ABSEN, 'Potongan Tidak Hadir', 'deduction', 'fixed', true, false, false, true, 100],
        [SalaryComponent::POT_TELAT, 'Potongan Terlambat', 'deduction', 'fixed', true, false, false, true, 105],
        [SalaryComponent::BPJS_KES, 'BPJS Kesehatan', 'deduction', 'fixed', false, false, false, true, 110],
        [SalaryComponent::BPJS_JHT, 'BPJS Jaminan Hari Tua', 'deduction', 'fixed', false, false, false, true, 120],
        [SalaryComponent::BPJS_JP, 'BPJS Jaminan Pensiun', 'deduction', 'fixed', false, false, false, true, 130],
        [SalaryComponent::PPH21, 'PPh Pasal 21', 'deduction', 'fixed', false, false, false, true, 140],
        [SalaryComponent::KASBON, 'Cicilan Kasbon', 'deduction', 'fixed', false, false, false, true, 150],
        ['POT_LAIN', 'Potongan Lain-lain', 'deduction', 'fixed', false, false, false, false, 160],
    ];

    public function run(): void
    {
        foreach (self::COMPONENTS as [$code, $name, $type, $method, $taxable, $bpjs, $overtime, $system, $sort]) {
            SalaryComponent::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'method' => $method,
                'taxable' => $taxable,
                'bpjs_base' => $bpjs,
                'overtime_base' => $overtime,
                'is_system' => $system,
                'sort' => $sort,
            ]);
        }

        PayrollRateSet::query()->firstOrCreate(
            ['effective_from' => '2026-01-01'],
            ['rates' => PayrollRateSet::DEFAULT_RATES, 'note' => 'Tarif bawaan Z-Guard'],
        );

        if (! TerRate::query()->exists()) {
            foreach (self::TER as $category => $rows) {
                foreach ($rows as [$max, $rate]) {
                    TerRate::query()->create(['category' => $category, 'max_income' => $max, 'rate' => $rate]);
                }
            }
        }
    }
}
