<?php

namespace App\Domain\Payroll;

use App\Domain\Audit\AuditLogger;
use App\Models\Employee;
use App\Models\EmployeeSalaryItem;
use App\Models\Position;
use App\Models\PositionSalaryItem;
use App\Models\SalaryComponent;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Simpan nominal gaji per jabatan atau per pegawai. Nominal kosong menghapus baris (pegawai kembali ikut bawaan jabatan).
 */
class SalaryStructure
{
    /**
     * @param  list<array{salary_component_id: int|string, amount: int|string|null}>  $items
     */
    public function sync(Position|Employee $owner, array $items): void
    {
        DB::transaction(function () use ($owner, $items): void {
            $keep = [];
            foreach ($items as $item) {
                if (blank($item['salary_component_id'] ?? null) || blank($item['amount'] ?? null)) {
                    continue;
                }

                $componentId = (int) $item['salary_component_id'];
                $owner->salaryItems()->updateOrCreate(['salary_component_id' => $componentId], ['amount' => (int) $item['amount']]);
                $keep[] = $componentId;
            }

            $owner->salaryItems()->whereNotIn('salary_component_id', $keep)->get()->each(fn (Model $item) => $item->delete());
        });
    }

    /**
     * Nominal efektif per kode komponen (bawaan jabatan ditimpa nominal pegawai).
     *
     * @return array<string, int>
     */
    public function effectiveAmounts(Employee $employee): array
    {
        $amounts = [];
        foreach ([$employee->position?->salaryItems ?? collect(), $employee->salaryItems] as $items) {
            foreach ($items as $item) {
                if ($item->component !== null) {
                    $amounts[$item->component->code] = (int) $item->amount;
                }
            }
        }

        return $amounts;
    }

    /**
     * Ringkasan singkat untuk tabel, mis. "Gaji Pokok Rp 5.000.000 · Uang Makan Rp 20.000/hari".
     *
     * @param  iterable<PositionSalaryItem|EmployeeSalaryItem>  $items
     */
    public static function summary(iterable $items): string
    {
        $parts = [];
        foreach ($items as $item) {
            if ($item->component === null) {
                continue;
            }
            $parts[] = sprintf(
                '%s %s%s',
                $item->component->name,
                Money::format((int) $item->amount),
                $item->component->method->value === 'daily' ? '/hari' : '',
            );
        }

        return $parts === [] ? '-' : implode(' · ', $parts);
    }

    public static function audit(string $event, Model $subject, int $items): void
    {
        app(AuditLogger::class)->record($event, $subject, ['items' => $items]);
    }

    /**
     * @return array<int, string>
     */
    public static function componentOptions(): array
    {
        return SalaryComponent::query()->assignable()->pluck('name', 'id')->all();
    }
}
