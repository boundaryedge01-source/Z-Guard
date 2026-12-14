<?php

namespace App\Exports;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Export pegawai dengan format kolom yang sama dengan template import.
 *
 * @implements WithMapping<Employee>
 */
class EmployeesExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * @param  Builder<Employee>  $query
     */
    public function __construct(private readonly Builder $query) {}

    /**
     * @return Builder<Employee>
     */
    public function query(): Builder
    {
        return $this->query->with(['department', 'position', 'branch', 'area', 'supervisor']);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_values(array_diff(EmployeesTemplateExport::HEADINGS, ['password']));
    }

    /**
     * @param  Employee  $employee
     * @return list<mixed>
     */
    public function map($employee): array
    {
        $sensitive = Employee::canViewSensitive();
        $secret = fn (?string $value): ?string => $sensitive ? $value : Employee::mask($value);

        return [
            $employee->nip,
            $employee->name,
            $employee->nickname,
            $employee->gender,
            $sensitive ? $employee->birth_date?->toDateString() : null,
            $employee->phone,
            $sensitive ? $employee->address : null,
            $secret($employee->nik),
            $secret($employee->npwp),
            $secret($employee->bpjs_kesehatan_no),
            $secret($employee->bpjs_ketenagakerjaan_no),
            $employee->emergency_contact_name,
            $employee->emergency_contact_relation,
            $employee->emergency_contact_phone,
            $employee->department?->code,
            $employee->position?->name,
            $employee->branch?->name,
            $employee->area?->name,
            $employee->supervisor?->nip,
            $employee->employment_status?->value,
            $employee->join_date?->toDateString(),
            $employee->contract_start?->toDateString(),
            $employee->contract_end?->toDateString(),
            $employee->bank_name,
            $secret($employee->bank_account_no),
            $sensitive ? $employee->bank_account_name : null,
        ];
    }
}
