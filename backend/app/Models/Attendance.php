<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Enums\AttendanceStatus;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_id', 'work_date', 'shift_id', 'area_id', 'scheduled_start', 'scheduled_end',
    'check_in_at', 'check_in_photo', 'check_in_lat', 'check_in_lng', 'check_in_distance_m',
    'check_out_at', 'check_out_photo', 'check_out_lat', 'check_out_lng', 'check_out_distance_m',
    'status', 'late_minutes', 'early_leave_minutes', 'note', 'device_info',
])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'scheduled_start' => 'immutable_datetime',
            'scheduled_end' => 'immutable_datetime',
            'check_in_at' => 'immutable_datetime',
            'check_out_at' => 'immutable_datetime',
            // Lokasi & perangkat adalah data pribadi: dienkripsi AES-256-GCM.
            'check_in_lat' => Encrypted::class.':float',
            'check_in_lng' => Encrypted::class.':float',
            'check_out_lat' => Encrypted::class.':float',
            'check_out_lng' => Encrypted::class.':float',
            'device_info' => 'encrypted',
            'status' => AttendanceStatus::class,
            'late_minutes' => 'integer',
            'early_leave_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
