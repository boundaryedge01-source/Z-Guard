<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'start_time', 'end_time', 'late_tolerance_minutes', 'is_active'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Area, $this>
     */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class)->withPivot('patrol_rounds');
    }

    /**
     * Shift melewati tengah malam (mis. 20:00 - 08:00).
     */
    public function crossesMidnight(): bool
    {
        return substr($this->end_time, 0, 5) <= substr($this->start_time, 0, 5);
    }

    /**
     * Jam mulai dan selesai shift untuk tanggal kerja tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function scheduleFor(CarbonImmutable $workDate): array
    {
        $date = $workDate->format('Y-m-d');
        $start = CarbonImmutable::parse("{$date} {$this->start_time}");
        $end = CarbonImmutable::parse("{$date} {$this->end_time}");

        if ($this->crossesMidnight()) {
            $end = $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * Label seperti "CMO Malam: 20:00 - 08:00".
     */
    public function getLabelAttribute(): string
    {
        return sprintf('%s: %s - %s', $this->name, substr($this->start_time, 0, 5), substr($this->end_time, 0, 5));
    }
}
