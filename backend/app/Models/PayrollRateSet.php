<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tarif penggajian yang berlaku mulai tanggal tertentu. Persentase disimpan dalam persen (mis. 3.7 = 3,7%).
 */
#[Fillable(['effective_from', 'rates', 'note'])]
class PayrollRateSet extends Model
{
    /**
     * Tarif bawaan: BPJS Kesehatan (Perpres 64/2020), BPJS Ketenagakerjaan (PP 44/2015, PP 45/2015, batas upah JP 2025),
     * biaya jabatan & PTKP (UU HPP, PMK 168/2023), lapisan Pasal 17 UU HPP. Cek ulang setiap awal tahun.
     *
     * @var array<string, mixed>
     */
    public const DEFAULT_RATES = [
        'bpjs_kes_employee' => 1.0,
        'bpjs_kes_company' => 4.0,
        'bpjs_kes_cap' => 12000000,
        'jht_employee' => 2.0,
        'jht_company' => 3.7,
        'jp_employee' => 1.0,
        'jp_company' => 2.0,
        'jp_cap' => 10547400,
        'jkk_company' => 0.24,
        'jkm_company' => 0.3,
        'biaya_jabatan_rate' => 5.0,
        'biaya_jabatan_monthly_cap' => 500000,
        'ptkp_base' => 54000000,
        'ptkp_married' => 4500000,
        'ptkp_dependent' => 4500000,
        'overtime_divisor' => 173,
        'pasal17' => [
            ['max' => 60000000, 'rate' => 5],
            ['max' => 250000000, 'rate' => 15],
            ['max' => 500000000, 'rate' => 25],
            ['max' => 5000000000, 'rate' => 30],
            ['max' => null, 'rate' => 35],
        ],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'rates' => 'array',
        ];
    }

    /**
     * Tarif yang berlaku pada tanggal tertentu, dilengkapi nilai bawaan untuk kunci yang belum diisi.
     *
     * @return array<string, mixed>
     */
    public static function ratesFor(CarbonInterface $date): array
    {
        $set = static::query()
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->orderByDesc('effective_from')
            ->first();

        return [...self::DEFAULT_RATES, ...($set?->rates ?? [])];
    }
}
