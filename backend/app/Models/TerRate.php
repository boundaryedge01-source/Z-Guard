<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu lapisan tarif efektif rata-rata PPh 21 bulanan (PP 58/2023).
 */
#[Fillable(['category', 'max_income', 'rate'])]
class TerRate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_income' => 'integer',
            'rate' => 'decimal:2',
        ];
    }

    /**
     * Tabel TER per kategori: [kategori => list<[batas atas|null, tarif %]>], urut dari lapisan terendah.
     *
     * @return array<string, list<array{0: ?int, 1: float}>>
     */
    public static function table(): array
    {
        $table = [];
        foreach (static::query()->orderBy('category')->orderByRaw('max_income is null')->orderBy('max_income')->get() as $row) {
            $table[$row->category][] = [$row->max_income, (float) $row->rate];
        }

        return $table;
    }
}
