<?php

namespace App\Exports;

use App\Models\Employee;
use App\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Gaji pegawai format lebar: satu kolom per kode komponen. Sama dengan format impor.
 * Kolom komponen berisi nominal khusus pegawai; kosong = ikut bawaan jabatan.
 *
 * @implements WithMapping<Employee>
 */
class SalariesExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * @var Collection<int, SalaryComponent>
     */
    private Collection $components;

    /**
     * @param  Builder<Employee>  $query
     */
    public function __construct(private readonly Builder $query, private readonly bool $template = false)
    {
        $this->components = SalaryComponent::query()->assignable()->get();
    }

    /**
     * @return Builder<Employee>
     */
    public function query(): Builder
    {
        return $this->query->with(['position.salaryItems.component', 'salaryItems.component', 'payrollProfile'])
            ->when($this->template, fn (Builder $query) => $query->limit(0));
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'nip', 'nama', 'jabatan', 'status_ptkp', 'bpjs_kesehatan', 'bpjs_ketenagakerjaan',
            ...$this->components->pluck('code')->all(),
        ];
    }

    /**
     * @param  Employee  $employee
     * @return list<mixed>
     */
    public function map($employee): array
    {
        $own = [];
        foreach ($employee->salaryItems as $item) {
            $own[$item->component?->code] = (int) $item->amount;
        }

        return [
            $employee->nip,
            $employee->name,
            $employee->position?->name,
            $employee->payrollProfile?->ptkp_status->value ?? 'TK/0',
            ($employee->payrollProfile?->bpjs_kesehatan ?? true) ? 'ya' : 'tidak',
            ($employee->payrollProfile?->bpjs_ketenagakerjaan ?? true) ? 'ya' : 'tidak',
            ...$this->components->map(fn (SalaryComponent $component): ?int => $own[$component->code] ?? null)->all(),
        ];
    }
}
