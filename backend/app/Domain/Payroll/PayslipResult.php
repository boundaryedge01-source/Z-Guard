<?php

namespace App\Domain\Payroll;

/**
 * Hasil hitung satu slip gaji.
 */
final readonly class PayslipResult
{
    /**
     * @param  list<array{code: string, name: string, type: string, amount: int, quantity_label: ?string, sort: int}>  $items
     * @param  list<int>  $paidInstallmentIds  cicilan kasbon yang dipotong pada slip ini
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $details  rincian perhitungan (disimpan terenkripsi di snapshot slip)
     */
    public function __construct(
        public array $items,
        public int $gross,
        public int $deductions,
        public int $net,
        public int $taxBruto,
        public int $pph21,
        public int $bpjsEmployee,
        public int $bpjsCompany,
        public int $pensionEmployee,
        public array $paidInstallmentIds,
        public array $warnings,
        public array $details,
    ) {}

    public function amountOf(string $code): int
    {
        return (int) array_sum(array_column(array_filter($this->items, fn (array $item): bool => $item['code'] === $code), 'amount'));
    }
}
