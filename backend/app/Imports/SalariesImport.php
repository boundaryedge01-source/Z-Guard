<?php

namespace App\Imports;

use App\Enums\PtkpStatus;
use App\Models\Employee;
use App\Models\SalaryComponent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use RuntimeException;
use Throwable;

/**
 * Impor gaji per NIP. Kolom kode komponen: kosong = tidak diubah, 0 = hapus nominal khusus (ikut bawaan jabatan).
 */
class SalariesImport implements ToCollection, WithHeadingRow
{
    public int $updated = 0;

    /**
     * @var list<string>
     */
    public array $errors = [];

    /**
     * @param  Collection<int, Collection<string, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        $components = SalaryComponent::query()->assignable()->get()->keyBy(fn (SalaryComponent $component): string => mb_strtolower($component->code));

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = $row->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)->all();
            if (blank($data['nip'] ?? null)) {
                continue;
            }

            try {
                DB::transaction(fn () => $this->importRow($data, $components));
                $this->updated++;
            } catch (Throwable $exception) {
                $this->errors[] = "Baris {$line}: {$exception->getMessage()}";
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<string, SalaryComponent>  $components
     */
    private function importRow(array $data, Collection $components): void
    {
        $employee = Employee::query()->where('nip', (string) $data['nip'])->first()
            ?? throw new RuntimeException("NIP {$data['nip']} tidak ditemukan.");

        $profile = [];
        if (filled($data['status_ptkp'] ?? null)) {
            $profile['ptkp_status'] = PtkpStatus::tryFrom(mb_strtoupper(str_replace(' ', '', (string) $data['status_ptkp'])))
                ?? throw new RuntimeException("Status PTKP {$data['status_ptkp']} tidak dikenal (contoh: TK/0, K/1).");
        }
        foreach (['bpjs_kesehatan', 'bpjs_ketenagakerjaan'] as $flag) {
            if (filled($data[$flag] ?? null)) {
                $profile[$flag] = in_array(mb_strtolower((string) $data[$flag]), ['ya', 'y', '1', 'true'], true);
            }
        }
        if ($profile !== []) {
            $employee->payrollProfile()->updateOrCreate([], $profile);
        }

        foreach ($components as $key => $component) {
            $value = $data[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_numeric($value) || $value < 0) {
                throw new RuntimeException("Nominal {$component->code} harus angka.");
            }

            if ((int) $value === 0) {
                $employee->salaryItems()->where('salary_component_id', $component->id)->get()->each->delete();

                continue;
            }

            $employee->salaryItems()->updateOrCreate(['salary_component_id' => $component->id], ['amount' => (int) round((float) $value)]);
        }
    }
}
