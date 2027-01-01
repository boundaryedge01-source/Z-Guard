<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'patrol_round_id', 'patrol_checkpoint_id', 'employee_id', 'scanned_at', 'photo_path',
    'latitude', 'longitude', 'distance_m', 'note', 'is_anomaly', 'device_info',
])]
class PatrolScan extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scanned_at' => 'immutable_datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_m' => 'integer',
            'is_anomaly' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PatrolRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(PatrolRound::class, 'patrol_round_id');
    }

    /**
     * @return BelongsTo<PatrolCheckpoint, $this>
     */
    public function checkpoint(): BelongsTo
    {
        return $this->belongsTo(PatrolCheckpoint::class, 'patrol_checkpoint_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
