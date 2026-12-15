<?php

namespace App\Models;

use App\Enums\SalaryComponentMethod;
use App\Enums\SalaryComponentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'type', 'method', 'taxable', 'bpjs_base', 'overtime_base', 'is_system', 'sort', 'is_active'])]
class SalaryComponent extends Model
{
    public const GAPOK = 'GAPOK';

    public const LEMBUR = 'LEMBUR';

    public const POT_ABSEN = 'POT_ABSEN';

    public const POT_TELAT = 'POT_TELAT';

    public const BPJS_KES = 'BPJS_KES';

    public const BPJS_JHT = 'BPJS_JHT';

    public const BPJS_JP = 'BPJS_JP';

    public const PPH21 = 'PPH21';

    public const KASBON = 'KASBON';

    /**
     * Komponen yang nilainya dihitung sistem, tidak diisi nominal per jabatan/pegawai.
     *
     * @var list<string>
     */
    public const CALCULATED = [
        self::LEMBUR, self::POT_ABSEN, self::POT_TELAT, self::BPJS_KES, self::BPJS_JHT, self::BPJS_JP, self::PPH21, self::KASBON,
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'method' => 'fixed',
        'taxable' => true,
        'bpjs_base' => false,
        'overtime_base' => false,
        'is_system' => false,
        'sort' => 100,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SalaryComponentType::class,
            'method' => SalaryComponentMethod::class,
            'taxable' => 'boolean',
            'bpjs_base' => 'boolean',
            'overtime_base' => 'boolean',
            'is_system' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function isCalculated(): bool
    {
        return in_array($this->code, self::CALCULATED, true);
    }

    /**
     * Komponen yang nominalnya diatur per jabatan atau per pegawai.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAssignable(Builder $query): void
    {
        $query->where('is_active', true)->whereNotIn('code', self::CALCULATED)->orderBy('sort')->orderBy('name');
    }

    /**
     * Komponen untuk koreksi manual pada slip.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAdjustable(Builder $query): void
    {
        $query->where('is_active', true)->whereNotIn('code', [self::PPH21, self::KASBON])->orderBy('sort')->orderBy('name');
    }
}
