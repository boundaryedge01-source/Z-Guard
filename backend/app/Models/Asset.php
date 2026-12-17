<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Enums\AssetStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Aset tetap perusahaan (rompi, HT, CCTV, kendaraan, laptop, ...).
 */
#[Fillable([
    'code', 'name', 'asset_category_id', 'serial_no', 'cost_center_id', 'branch_id', 'area_id', 'holder_employee_id',
    'acquired_on', 'cost', 'residual', 'status', 'expenditure_id', 'journal_id', 'notes',
])]
class Asset extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AssetStatus::class,
            'acquired_on' => 'immutable_date',
            'cost' => Encrypted::class.':integer',
            'residual' => Encrypted::class.':integer',
            'notes' => Encrypted::class,
        ];
    }

    /**
     * Kode aset berikutnya, misalnya AST-2027-0001.
     */
    public static function nextCode(int $year): string
    {
        $prefix = sprintf('AST-%d-', $year);
        $last = static::query()->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');
        $next = $last !== null ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return BelongsTo<AssetCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    /**
     * @return BelongsTo<CostCenter, $this>
     */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'holder_employee_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Expenditure, $this>
     */
    public function expenditure(): BelongsTo
    {
        return $this->belongsTo(Expenditure::class);
    }

    /**
     * @return HasMany<AssetAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->latest('assigned_at');
    }

    /**
     * @return HasOne<AssetAssignment, $this>
     */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)->whereNull('returned_at')->latestOfMany('assigned_at');
    }

    /**
     * @return HasMany<AssetDepreciation, $this>
     */
    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class)->orderBy('period');
    }

    /**
     * @return HasOne<AssetDisposal, $this>
     */
    public function disposal(): HasOne
    {
        return $this->hasOne(AssetDisposal::class);
    }

    public function accumulatedDepreciation(): int
    {
        return (int) $this->depreciations->sum('amount');
    }

    public function bookValue(): int
    {
        return (int) $this->cost - $this->accumulatedDepreciation();
    }
}
