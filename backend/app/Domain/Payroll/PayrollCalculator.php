<?php

namespace App\Domain\Payroll;

use App\Domain\Overtime\OvertimeCalculator;
use App\Models\SalaryComponent;
use App\Support\Money;

/**
 * Mesin hitung gaji bulanan. Murni (tanpa database), semua nominal rupiah bulat.
 *
 * Urutan: pendapatan (prorata, harian, lembur) → potongan kehadiran → BPJS → PPh 21 → kasbon → gaji bersih.
 * PPh 21 memakai TER bulanan (PP 58/2023) untuk Januari–November, dan Pasal 17 setahun pada Desember
 * atau bulan terakhir bekerja, dikurangi PPh 21 yang sudah dipotong (PMK 168/2023).
 */
class PayrollCalculator
{
    /**
     * @var list<array{code: string, name: string, type: string, amount: int, quantity_label: ?string, sort: int}>
     */
    private array $items = [];

    public function calculate(PayrollInput $input): PayslipResult
    {
        $this->items = [];
        $warnings = $input->warnings;
        $rates = $input->rates;

        $taxableEarnings = 0;
        $brutoReductions = 0;
        $bpjsBase = 0;
        $overtimeBase = 0;
        $basicSalary = 0;
        $prorated = $input->workingDays > 0 && $input->employedWorkingDays < $input->workingDays;

        foreach ($input->components as $component) {
            $amount = $component['amount'];
            if ($amount === 0) {
                continue;
            }

            if ($component['type'] === 'earning' && $component['method'] === 'fixed') {
                $bpjsBase += $component['bpjs_base'] ? $amount : 0;
                $overtimeBase += $component['overtime_base'] ? $amount : 0;
                $basicSalary += $component['code'] === SalaryComponent::GAPOK ? $amount : 0;
            }

            [$value, $label] = match (true) {
                $component['method'] === 'daily' => [
                    $amount * $input->daysPresent,
                    sprintf('%d hari × %s', $input->daysPresent, Money::format($amount)),
                ],
                $prorated => [
                    $input->workingDays > 0 ? intdiv($amount * $input->employedWorkingDays, $input->workingDays) : 0,
                    sprintf('prorata %d/%d hari kerja', $input->employedWorkingDays, $input->workingDays),
                ],
                default => [$amount, null],
            };

            if ($value === 0) {
                continue;
            }

            $this->add($component['code'], $component['name'], $component['type'], $value, $label, $component['sort']);
            if ($component['taxable']) {
                $component['type'] === 'earning' ? $taxableEarnings += $value : $brutoReductions += $value;
            }
        }

        // Upah lembur: 1/173 × upah sebulan (gaji pokok + tunjangan tetap) × jam lembur setelah pengali.
        if ($input->overtime !== []) {
            $minutes = (int) array_sum(array_column($input->overtime, 'minutes'));
            $weighted = array_sum(array_map(
                fn (array $row): float => OvertimeCalculator::weightedHours($row['minutes'], $row['day_type'], $input->workdaysPerWeek),
                $input->overtime,
            ));
            $divisor = max(1, (int) $rates['overtime_divisor']);
            $pay = (int) round($overtimeBase * $weighted / $divisor);
            if ($pay > 0) {
                $this->add(SalaryComponent::LEMBUR, 'Upah Lembur', 'earning', $pay, sprintf(
                    '%s jam, setara %s jam',
                    $this->hours($minutes / 60),
                    $this->hours($weighted),
                ), 50);
                $taxableEarnings += $pay;
            } elseif ($overtimeBase === 0) {
                $warnings[] = 'Ada lembur disetujui tetapi belum ada komponen dasar lembur (gaji pokok/tunjangan tetap).';
            }
        }

        // Potongan tidak hadir: gaji pokok ÷ hari kerja × hari alpa/izin yang memotong gaji.
        $absentDays = min($input->absentDays, $input->employedWorkingDays);
        if ($absentDays > 0 && $basicSalary > 0 && $input->workingDays > 0) {
            $cut = intdiv($basicSalary * $absentDays, $input->workingDays);
            $this->add(SalaryComponent::POT_ABSEN, 'Potongan Tidak Hadir', 'deduction', $cut, sprintf('%d hari', $absentDays), 100);
            $brutoReductions += $cut;
        }

        if ($input->lateMinutes > 0 && $input->lateDeductionPerMinute > 0) {
            $cut = $input->lateMinutes * $input->lateDeductionPerMinute;
            $this->add(SalaryComponent::POT_TELAT, 'Potongan Terlambat', 'deduction', $cut, sprintf('%d menit', $input->lateMinutes), 105);
            $brutoReductions += $cut;
        }

        foreach ($input->adjustments as $adjustment) {
            if ($adjustment['amount'] === 0) {
                continue;
            }

            $this->add($adjustment['code'], $adjustment['name'], $adjustment['type'], $adjustment['amount'], 'penyesuaian', $adjustment['sort']);
            if ($adjustment['taxable']) {
                $adjustment['type'] === 'earning' ? $taxableEarnings += $adjustment['amount'] : $brutoReductions += $adjustment['amount'];
            }
        }

        // BPJS dari upah sebulan (komponen tetap bertanda dasar BPJS), dengan batas upah Kesehatan dan JP.
        $kesBase = min($bpjsBase, (int) $rates['bpjs_kes_cap']);
        $jpBase = min($bpjsBase, (int) $rates['jp_cap']);
        $kesEmployee = $input->bpjsKesehatan ? $this->percent($kesBase, $rates['bpjs_kes_employee']) : 0;
        $kesCompany = $input->bpjsKesehatan ? $this->percent($kesBase, $rates['bpjs_kes_company']) : 0;
        $tk = $input->bpjsKetenagakerjaan;
        $jhtEmployee = $tk ? $this->percent($bpjsBase, $rates['jht_employee']) : 0;
        $jhtCompany = $tk ? $this->percent($bpjsBase, $rates['jht_company']) : 0;
        $jpEmployee = $tk && $input->bpjsJp ? $this->percent($jpBase, $rates['jp_employee']) : 0;
        $jpCompany = $tk && $input->bpjsJp ? $this->percent($jpBase, $rates['jp_company']) : 0;
        $jkk = $tk ? $this->percent($bpjsBase, $rates['jkk_company']) : 0;
        $jkm = $tk ? $this->percent($bpjsBase, $rates['jkm_company']) : 0;

        if (($input->bpjsKesehatan || $tk) && $bpjsBase === 0) {
            $warnings[] = 'Belum ada komponen dasar BPJS, iuran BPJS tidak dihitung.';
        }

        $this->add(SalaryComponent::BPJS_KES, 'BPJS Kesehatan', 'deduction', $kesEmployee, $this->rateLabel($rates['bpjs_kes_employee'], $kesBase), 110);
        $this->add(SalaryComponent::BPJS_JHT, 'BPJS Jaminan Hari Tua', 'deduction', $jhtEmployee, $this->rateLabel($rates['jht_employee'], $bpjsBase), 120);
        $this->add(SalaryComponent::BPJS_JP, 'BPJS Jaminan Pensiun', 'deduction', $jpEmployee, $this->rateLabel($rates['jp_employee'], $jpBase), 130);
        $this->add('PT_BPJS_KES', 'BPJS Kesehatan (perusahaan)', 'company', $kesCompany, $this->rateLabel($rates['bpjs_kes_company'], $kesBase), 200);
        $this->add('PT_BPJS_JHT', 'BPJS JHT (perusahaan)', 'company', $jhtCompany, $this->rateLabel($rates['jht_company'], $bpjsBase), 210);
        $this->add('PT_BPJS_JP', 'BPJS JP (perusahaan)', 'company', $jpCompany, $this->rateLabel($rates['jp_company'], $jpBase), 220);
        $this->add('PT_BPJS_JKK', 'BPJS JKK (perusahaan)', 'company', $jkk, $this->rateLabel($rates['jkk_company'], $bpjsBase), 230);
        $this->add('PT_BPJS_JKM', 'BPJS JKM (perusahaan)', 'company', $jkm, $this->rateLabel($rates['jkm_company'], $bpjsBase), 240);

        $pensionEmployee = $jhtEmployee + $jpEmployee;

        // Penghasilan bruto PPh 21: pendapatan kena pajak + premi JKK, JKM, dan BPJS Kesehatan yang dibayar perusahaan.
        $taxBruto = max(0, $taxableEarnings - $brutoReductions) + $jkk + $jkm + $kesCompany;
        $category = $input->ptkp->terCategory();
        $details = [
            'working_days' => $input->workingDays,
            'employed_working_days' => $input->employedWorkingDays,
            'days_present' => $input->daysPresent,
            'absent_days' => $absentDays,
            'late_minutes' => $input->lateMinutes,
            'bpjs_base' => $bpjsBase,
            'overtime_base' => $overtimeBase,
            'ptkp_status' => $input->ptkp->value,
            'ter_category' => $category,
            'pension_employee' => $pensionEmployee,
            'tax_method' => $input->isFinalMonth ? 'pasal17' : 'ter',
        ];

        if ($input->isFinalMonth) {
            [$pph21, $annual] = $this->annualTax($input, $taxBruto, $pensionEmployee);
            $details['annual'] = $annual;
            $label = $pph21 < 0 ? 'kelebihan potong dikembalikan' : 'perhitungan setahun (Pasal 17)';
        } else {
            $terRate = $this->terRate($input->terTable[$category] ?? [], $taxBruto);
            $pph21 = $this->percent($taxBruto, $terRate, floor: true);
            $details['ter_rate'] = $terRate;
            $label = sprintf('TER %s %s%%', $category, $this->number($terRate));
        }
        $this->add(SalaryComponent::PPH21, 'PPh Pasal 21', 'deduction', $pph21, $label, 140);

        // Kasbon dipotong selama gaji bersih tidak minus; cicilan yang tidak muat ditunda ke bulan berikutnya.
        $net = $this->sum('earning') - $this->sum('deduction');
        $paidInstallments = [];
        foreach ($input->installments as $installment) {
            if ($installment['amount'] <= $net) {
                $this->add(SalaryComponent::KASBON, 'Cicilan Kasbon', 'deduction', $installment['amount'], $installment['label'], 150);
                $net -= $installment['amount'];
                $paidInstallments[] = $installment['id'];

                continue;
            }

            $warnings[] = sprintf('Cicilan kasbon %s (%s) ditunda karena gaji bersih tidak mencukupi.', $installment['label'], Money::format($installment['amount']));
        }

        $gross = $this->sum('earning');
        $deductions = $this->sum('deduction');
        $net = $gross - $deductions;
        if ($net < 0) {
            $warnings[] = 'Gaji bersih minus. Periksa potongan dan penyesuaian pegawai ini.';
        }

        usort($this->items, fn (array $a, array $b): int => [$a['sort'], $a['code']] <=> [$b['sort'], $b['code']]);

        return new PayslipResult(
            items: $this->items,
            gross: $gross,
            deductions: $deductions,
            net: $net,
            taxBruto: $taxBruto,
            pph21: $pph21,
            bpjsEmployee: $kesEmployee + $jhtEmployee + $jpEmployee,
            bpjsCompany: $kesCompany + $jhtCompany + $jpCompany + $jkk + $jkm,
            pensionEmployee: $pensionEmployee,
            paidInstallmentIds: $paidInstallments,
            warnings: array_values(array_unique($warnings)),
            details: $details,
        );
    }

    /**
     * PPh 21 bulan terakhir: Pasal 17 atas PKP setahun dikurangi PPh 21 yang sudah dipotong Januari s.d. bulan lalu.
     *
     * @return array{0: int, 1: array<string, int>}
     */
    private function annualTax(PayrollInput $input, int $taxBruto, int $pensionEmployee): array
    {
        $rates = $input->rates;
        $months = $input->ytd['months'] + 1;
        $bruto = $input->ytd['bruto'] + $taxBruto;
        $jobCost = min($this->percent($bruto, $rates['biaya_jabatan_rate']), (int) $rates['biaya_jabatan_monthly_cap'] * $months);
        $pension = $input->ytd['pension'] + $pensionEmployee;
        $neto = $bruto - $jobCost - $pension;
        $ptkp = (int) $rates['ptkp_base']
            + ($input->ptkp->isMarried() ? (int) $rates['ptkp_married'] : 0)
            + $input->ptkp->dependents() * (int) $rates['ptkp_dependent'];
        $pkp = max(0, intdiv($neto - $ptkp, 1000) * 1000);
        $annualTax = $this->progressiveTax($pkp, $rates['pasal17']);

        return [$annualTax - $input->ytd['pph21'], [
            'months' => $months,
            'bruto' => $bruto,
            'job_cost' => $jobCost,
            'pension' => $pension,
            'neto' => $neto,
            'ptkp' => $ptkp,
            'pkp' => $pkp,
            'annual_tax' => $annualTax,
            'withheld' => $input->ytd['pph21'],
        ]];
    }

    /**
     * @param  list<array{max: ?int, rate: float|int}>  $brackets
     */
    private function progressiveTax(int $pkp, array $brackets): int
    {
        $tax = 0;
        $lower = 0;
        foreach ($brackets as $bracket) {
            // Batas kosong (null atau "" dari formulir) = lapisan teratas.
            $upper = isset($bracket['max']) && $bracket['max'] !== '' ? (int) $bracket['max'] : null;
            $slice = ($upper === null ? $pkp : min($pkp, $upper)) - $lower;
            if ($slice <= 0) {
                break;
            }

            $tax += $this->percent($slice, $bracket['rate'], floor: true);
            if ($upper === null) {
                break;
            }
            $lower = $upper;
        }

        return $tax;
    }

    /**
     * @param  list<array{0: ?int, 1: float}>  $rows
     */
    private function terRate(array $rows, int $bruto): float
    {
        foreach ($rows as [$max, $rate]) {
            if ($max === null || $bruto <= $max) {
                return (float) $rate;
            }
        }

        return 0.0;
    }

    /**
     * Persentase dengan aritmetika bilangan bulat (basis poin) agar tidak ada galat pembulatan float.
     */
    private function percent(int $amount, float|int|string $rate, bool $floor = false): int
    {
        $basisPoints = (int) round((float) $rate * 100);
        $value = $amount * $basisPoints;

        return $floor ? intdiv($value, 10000) : (int) round($value / 10000);
    }

    private function add(string $code, string $name, string $type, int $amount, ?string $label, int $sort): void
    {
        if ($amount === 0) {
            return;
        }

        $this->items[] = ['code' => $code, 'name' => $name, 'type' => $type, 'amount' => $amount, 'quantity_label' => $label, 'sort' => $sort];
    }

    private function sum(string $type): int
    {
        return (int) array_sum(array_column(array_filter($this->items, fn (array $item): bool => $item['type'] === $type), 'amount'));
    }

    private function rateLabel(float|int|string $rate, int $base): string
    {
        return sprintf('%s%% × %s', $this->number((float) $rate), Money::format($base));
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }

    private function hours(float $hours): string
    {
        return $this->number(round($hours, 2));
    }
}
