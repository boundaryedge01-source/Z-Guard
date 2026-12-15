<?php

namespace App\Exports;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipItem;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Laporan Excel satu periode gaji: rekap, transfer bank, BPJS, atau PPh 21.
 * NIK, NPWP, nomor BPJS, dan rekening hanya ditulis lengkap untuk pemegang permission employees.sensitive.
 */
class PayrollPeriodExport implements FromCollection, ShouldAutoSize, WithHeadings, WithTitle
{
    public const REPORTS = [
        'recap' => 'Rekap gaji',
        'bank' => 'Transfer bank',
        'bpjs' => 'Iuran BPJS',
        'pph21' => 'PPh 21',
    ];

    /**
     * @var Collection<int, Payslip>
     */
    private Collection $payslips;

    /**
     * @var list<array{0: string, 1: string}>
     */
    private array $componentColumns = [];

    public function __construct(private readonly PayrollPeriod $period, private readonly string $report)
    {
        $this->payslips = $period->payslips()
            ->with(['items', 'employee.position', 'employee.department', 'employee.payrollProfile'])
            ->get()
            ->sortBy(fn (Payslip $payslip): string => (string) $payslip->employee?->nip)
            ->values();

        if ($report === 'recap') {
            $this->componentColumns = $this->payslips->flatMap->items
                ->sortBy('sort')
                ->unique('code')
                ->map(fn (PayslipItem $item): array => [$item->code, $item->name.($item->type->value === 'company' ? ' (perusahaan)' : '')])
                ->values()
                ->all();
        }
    }

    public function title(): string
    {
        return self::REPORTS[$this->report].' '.$this->period->code();
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return match ($this->report) {
            'bank' => ['NIP', 'Nama', 'Bank', 'No. rekening', 'Atas nama', 'Nominal transfer', 'Keterangan'],
            'bpjs' => [
                'NIP', 'Nama', 'No. BPJS Kesehatan', 'No. BPJS Ketenagakerjaan', 'Dasar upah',
                'Kes pegawai', 'Kes perusahaan', 'JHT pegawai', 'JHT perusahaan', 'JP pegawai', 'JP perusahaan', 'JKK', 'JKM', 'Total iuran',
            ],
            'pph21' => ['NIP', 'Nama', 'NIK', 'NPWP', 'PTKP', 'Metode', 'Kategori TER', 'Tarif TER (%)', 'Penghasilan bruto', 'PPh 21'],
            default => [
                'NIP', 'Nama', 'Jabatan', 'Divisi', 'Hari kerja', 'Hadir',
                ...array_column($this->componentColumns, 1),
                'Total pendapatan', 'Total potongan', 'Gaji bersih', 'Peringatan',
            ],
        };
    }

    public function collection(): Collection
    {
        $sensitive = Employee::canViewSensitive();
        $secret = fn (?string $value): ?string => $sensitive ? $value : Employee::mask($value);

        return $this->payslips->map(function (Payslip $payslip) use ($secret): array {
            $employee = $payslip->employee;
            $amount = fn (string $code): int => (int) $payslip->items->where('code', $code)->sum('amount');
            $snapshot = $payslip->snapshot ?? [];

            return match ($this->report) {
                'bank' => [
                    $employee?->nip, $employee?->name, $employee?->bank_name, $secret($employee?->bank_account_no),
                    $employee?->bank_account_name, $payslip->net, 'Gaji '.$this->period->label(),
                ],
                'bpjs' => [
                    $employee?->nip, $employee?->name, $secret($employee?->bpjs_kesehatan_no), $secret($employee?->bpjs_ketenagakerjaan_no),
                    $snapshot['bpjs_base'] ?? 0,
                    $amount('BPJS_KES'), $amount('PT_BPJS_KES'), $amount('BPJS_JHT'), $amount('PT_BPJS_JHT'),
                    $amount('BPJS_JP'), $amount('PT_BPJS_JP'), $amount('PT_BPJS_JKK'), $amount('PT_BPJS_JKM'),
                    $payslip->bpjs_employee + $payslip->bpjs_company,
                ],
                'pph21' => [
                    $employee?->nip, $employee?->name, $secret($employee?->nik), $secret($employee?->npwp),
                    $snapshot['ptkp_status'] ?? null,
                    ($snapshot['tax_method'] ?? 'ter') === 'pasal17' ? 'Pasal 17 (setahun)' : 'TER bulanan',
                    $snapshot['ter_category'] ?? null, $snapshot['ter_rate'] ?? null,
                    $payslip->tax_bruto, $payslip->pph21,
                ],
                default => [
                    $employee?->nip, $employee?->name, $snapshot['employee']['position'] ?? $employee?->position?->name, $employee?->department?->name,
                    $snapshot['working_days'] ?? null, $snapshot['days_present'] ?? null,
                    ...array_map(fn (array $column): int => $amount($column[0]), $this->componentColumns),
                    $payslip->gross, $payslip->deductions, $payslip->net, implode('; ', $payslip->warnings()),
                ],
            };
        });
    }
}
