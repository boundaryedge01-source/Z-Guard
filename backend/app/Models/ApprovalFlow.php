<?php

namespace App\Models;

use App\Enums\RequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['request_type', 'department_id', 'name', 'is_active'])]
class ApprovalFlow extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_type' => RequestType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<ApprovalFlowStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalFlowStep::class)->orderBy('sequence');
    }

    /**
     * Alur khusus divisi pegawai bila ada dan aktif, selain itu alur bawaan.
     */
    public static function resolveFor(RequestType $type, ?int $departmentId): ?self
    {
        return static::query()
            ->with('steps.position', 'steps.user')
            ->where('request_type', $type->value)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('department_id')->when(
                $departmentId !== null,
                fn ($query) => $query->orWhere('department_id', $departmentId),
            ))
            ->orderByRaw('department_id is null')
            ->first();
    }
}
