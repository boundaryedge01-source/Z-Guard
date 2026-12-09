<?php

namespace App\Http\Resources;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'work_date' => $this->work_date->toDateString(),
            'shift' => new ShiftResource($this->whenLoaded('shift')),
            'area' => $this->whenLoaded('area', fn () => ['id' => $this->area->id, 'name' => $this->area->name]),
            'scheduled_start' => $this->scheduled_start?->toIso8601String(),
            'scheduled_end' => $this->scheduled_end?->toIso8601String(),
            'check_in_at' => $this->check_in_at?->toIso8601String(),
            'check_out_at' => $this->check_out_at?->toIso8601String(),
            'check_in_photo_url' => $this->check_in_photo ? route('api.v1.attendances.photo', [$this->id, 'in']) : null,
            'check_out_photo_url' => $this->check_out_photo ? route('api.v1.attendances.photo', [$this->id, 'out']) : null,
            'check_in_distance_m' => $this->check_in_distance_m,
            'check_out_distance_m' => $this->check_out_distance_m,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'late_minutes' => $this->late_minutes,
            'early_leave_minutes' => $this->early_leave_minutes,
            'note' => $this->note,
        ];
    }
}
