<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Enums\ExpenditureKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anggaran pengeluaran per divisi per tahun (hanya peringatan, tidak memblokir pengajuan).
 */
#[Fillable(['department_id', 'year', 'kind', 'amount'])]
class Budget extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'kind' => ExpenditureKind::class,
            'amount' => Encrypted::class.':integer',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
