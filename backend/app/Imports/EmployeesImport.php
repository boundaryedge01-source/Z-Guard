<?php

namespace App\Imports;

use App\Domain\Employees\EmployeeAccountService;
use App\Domain\Tenancy\EmployeeQuota;
use App\Enums\EmploymentStatus;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Import pegawai dari template Excel. Baris dengan NIP yang sudah ada akan diperbarui.
 */
class EmployeesImport implements ToCollection, WithHeadingRow
{
    public int $created = 0;

    public int $updated = 0;

    /**
     * @var list<string>
     */
    public array $errors = [];

    public function __construct(private readonly EmployeeAccountService $accounts) {}

    /**
     * @param  Collection<int, Collection<string, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = $row->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)->all();

            if (blank($data['nip'] ?? null) && blank($data['nama'] ?? null)) {
                continue;
            }

            try {
                $this->importRow($data, $line);
            } catch (Throwable $exception) {
                $this->errors[] = "Baris {$line}: {$exception->getMessage()}";
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function importRow(array $data, int $line): void
    {
        $validator = Validator::make($data, [
            'nip' => ['required', 'max:30'],
            'nama' => ['required', 'max:255'],
            'jenis_kelamin' => ['nullable', 'in:L,P,l,p'],
            'status' => ['nullable', 'in:kontrak,tetap,Kontrak,Tetap,KONTRAK,TETAP'],
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
            'npwp' => ['nullable', 'regex:/^(?:\D*\d){15,16}\D*$/'],
        ], [
            'nik.regex' => 'NIK harus 16 angka (atur format sel Excel sebagai Teks agar angka tidak berubah).',
            'npwp.regex' => 'NPWP harus 15 atau 16 angka.',
            'nip.required' => 'NIP wajib diisi.',
            'nama.required' => 'Nama wajib diisi.',
            'jenis_kelamin.in' => 'Jenis kelamin harus L atau P.',
            'status.in' => 'Status harus kontrak atau tetap.',
        ]);

        if ($validator->fails()) {
            $this->errors[] = "Baris {$line}: ".implode(' ', $validator->errors()->all());

            return;
        }

        $lookups = [
            'department_id' => $this->lookup(Department::class, 'code', $data['kode_departemen'] ?? null, 'Departemen'),
            'position_id' => $this->lookup(Position::class, 'name', $data['jabatan'] ?? null, 'Jabatan'),
            'branch_id' => $this->lookup(Branch::class, 'name', $data['cabang'] ?? null, 'Cabang'),
            'area_id' => $this->lookup(Area::class, 'name', $data['area'] ?? null, 'Area'),
            'supervisor_id' => $this->lookup(Employee::class, 'nip', $data['nip_atasan'] ?? null, 'Atasan (NIP)'),
        ];

        $attributes = array_filter([
            'name' => $data['nama'],
            'nickname' => $data['nama_panggilan'] ?? null,
            'gender' => filled($data['jenis_kelamin'] ?? null) ? strtoupper($data['jenis_kelamin']) : null,
            'birth_date' => $this->date($data['tanggal_lahir'] ?? null),
            'phone' => isset($data['no_hp']) ? (string) $data['no_hp'] : null,
            'address' => $data['alamat'] ?? null,
            'nik' => isset($data['nik']) ? (string) $data['nik'] : null,
            'npwp' => isset($data['npwp']) ? (string) $data['npwp'] : null,
            'bpjs_kesehatan_no' => isset($data['bpjs_kesehatan']) ? (string) $data['bpjs_kesehatan'] : null,
            'bpjs_ketenagakerjaan_no' => isset($data['bpjs_ketenagakerjaan']) ? (string) $data['bpjs_ketenagakerjaan'] : null,
            'emergency_contact_name' => $data['kontak_darurat_nama'] ?? null,
            'emergency_contact_relation' => $data['kontak_darurat_hubungan'] ?? null,
            'emergency_contact_phone' => isset($data['kontak_darurat_hp']) ? (string) $data['kontak_darurat_hp'] : null,
            'employment_status' => filled($data['status'] ?? null) ? EmploymentStatus::from(strtolower($data['status'])) : null,
            'join_date' => $this->date($data['tanggal_masuk'] ?? null),
            'contract_start' => $this->date($data['mulai_kontrak'] ?? null),
            'contract_end' => $this->date($data['akhir_kontrak'] ?? null),
            'bank_name' => $data['bank'] ?? null,
            'bank_account_no' => isset($data['no_rekening']) ? (string) $data['no_rekening'] : null,
            'bank_account_name' => $data['nama_rekening'] ?? null,
            ...$lookups,
        ], fn (mixed $value): bool => filled($value));

        DB::transaction(function () use ($data, $attributes): void {
            $employee = Employee::withTrashed()->firstOrNew(['nip' => (string) $data['nip']]);
            $isNew = ! $employee->exists;

            if (filled($attributes['nik'] ?? null) && Employee::withTrashed()
                ->whereBlind('nik', $attributes['nik'])
                ->when(! $isNew, fn ($query) => $query->whereKeyNot($employee->getKey()))
                ->exists()) {
                throw new \InvalidArgumentException('NIK sudah dipakai pegawai lain.');
            }

            if ($isNew || $employee->trashed()) {
                app(EmployeeQuota::class)->ensureAvailable();
            }

            $employee->fill($attributes);
            if ($employee->trashed()) {
                $employee->restore();
            }
            $employee->save();

            $this->accounts->sync($employee, filled($data['password'] ?? null) ? (string) $data['password'] : (string) $data['nip']);

            $isNew ? $this->created++ : $this->updated++;
        });
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function lookup(string $model, string $column, mixed $value, string $label): ?int
    {
        if (blank($value)) {
            return null;
        }

        $id = $model::query()->where($column, (string) $value)->value('id');

        if ($id === null) {
            throw new \RuntimeException("{$label} \"{$value}\" tidak ditemukan.");
        }

        return $id;
    }

    private function date(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (is_numeric($value)) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        return CarbonImmutable::parse((string) $value)->toDateString();
    }
}
