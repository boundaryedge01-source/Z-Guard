<?php

namespace App\Models;

use App\Enums\PatrolRoundStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu ronde patroli seorang petugas dalam satu shift. Dibuat saat absen masuk.
 */
#[Fillable([
    'attendance_id', 'employee_id', 'area_id', 'shift_id', 'work_date', 'round_no', 'rounds_total',
    'window_start', 'window_end', 'checkpoints_total', 'scans_count', 'status',
])]
class PatrolRound extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'round_no' => 'integer',
            'rounds_total' => 'integer',
            'window_start' => 'immutable_datetime',
            'window_end' => 'immutable_datetime',
            'checkpoints_total' => 'integer',
            'scans_count' => 'integer',
            'status' => PatrolRoundStatus::class,
        ];
    }

    /**
     * Status saat ini menurut jam dan jumlah titik yang sudah dipindai.
     */
    public function statusAt(?CarbonImmutable $now = null): PatrolRoundStatus
    {
        $now ??= CarbonImmutable::now();

        return match (true) {
            $this->checkpoints_total > 0 && $this->scans_count >= $this->checkpoints_total => PatrolRoundStatus::Done,
            $now->lessThan($this->window_start) => PatrolRoundStatus::Waiting,
            $now->lessThanOrEqualTo($this->window_end) => PatrolRoundStatus::Running,
            $this->scans_count > 0 => PatrolRoundStatus::Partial,
            default => PatrolRoundStatus::Missed,
        };
    }

    /**
     * Simpan status terbaru (dipakai setelah pindai dan saat ronde ditutup).
     */
    public function refreshStatus(?CarbonImmutable $now = null): void
    {
        $this->scans_count = $this->scans()->count();
        $this->status = $this->statusAt($now);
        $this->save();
    }

    public function isOpenAt(CarbonImmutable $now): bool
    {
        return $now->greaterThanOrEqualTo($this->window_start) && $now->lessThanOrEqualTo($this->window_end);
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return HasMany<PatrolScan, $this>
     */
    public function scans(): HasMany
    {
        return $this->hasMany(PatrolScan::class);
    }
}
