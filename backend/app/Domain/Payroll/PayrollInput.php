<?php

namespace App\Domain\Payroll;

use App\Enums\OvertimeDayType;
use App\Enums\PtkpStatus;

/**
 * Seluruh data yang dibutuhkan untuk menghitung satu slip gaji, tanpa akses database.
 */
final readonly class PayrollInput
{
    /**
     * @param  list<array{code: string, name: string, type: string, method: string, amount: int, taxable: bool, bpjs_base: bool, overtime_base: bool, sort: int}>  $components
     *                                                                                                                                                                          komponen gaji (bawaan jabatan + ubahan pegawai), nominal per bulan atau per hari
     * @param  list<array{minutes: int, day_type: OvertimeDayType}>  $overtime  lembur yang disetujui pada periode
     * @param  list<array{code: string, name: string, type: string, amount: int, taxable: bool, sort: int}>  $adjustments  koreksi manual
     * @param  list<array{id: int, amount: int, label: string}>  $installments  cicilan kasbon jatuh tempo, urut dari yang terlama
     * @param  array{bruto: int, pph21: int, pension: int, months: int}  $ytd  akumulasi slip bulan-bulan sebelumnya pada tahun yang sama
     * @param  array<string, mixed>  $rates  tarif dari PayrollRateSet
     * @param  array<string, list<array{0: ?int, 1: float}>>  $terTable  tabel TER per kategori
     */
    public function __construct(
        public int $month,
        public PtkpStatus $ptkp,
        public array $components,
        public int $workingDays,
        public int $employedWorkingDays,
        public array $rates,
        public array $terTable,
        public bool $bpjsKesehatan = true,
        public bool $bpjsKetenagakerjaan = true,
        public bool $bpjsJp = true,
        public int $daysPresent = 0,
        public int $absentDays = 0,
        public int $lateMinutes = 0,
        public int $lateDeductionPerMinute = 0,
        public array $overtime = [],
        public int $workdaysPerWeek = 6,
        public array $adjustments = [],
        public array $installments = [],
        public bool $isFinalMonth = false,
        public array $ytd = ['bruto' => 0, 'pph21' => 0, 'pension' => 0, 'months' => 0],
        public array $warnings = [],
    ) {}
}
