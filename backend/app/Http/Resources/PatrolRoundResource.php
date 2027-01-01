<?php

namespace App\Http\Resources;

use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use App\Models\PatrolScan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu ronde patroli beserta titik-titik areanya: sudah dipindai (jam, catatan, kejanggalan) atau belum.
 *
 * @mixin PatrolRound
 */
class PatrolRoundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->statusAt();
        $scans = $this->relationLoaded('scans') ? $this->scans->keyBy('patrol_checkpoint_id') : collect();
        $checkpoints = $this->area?->relationLoaded('checkpoints') ? $this->area->checkpoints : collect();

        // Titik yang sudah dinonaktifkan tetap tampil bila sempat dipindai di ronde ini.
        $visible = $checkpoints->filter(fn (PatrolCheckpoint $checkpoint): bool => $checkpoint->is_active || $scans->has($checkpoint->id));

        return [
            'id' => $this->id,
            'round_no' => $this->round_no,
            'rounds_total' => $this->rounds_total,
            'work_date' => $this->work_date?->toDateString(),
            'window_start' => $this->window_start->toIso8601String(),
            'window_end' => $this->window_end->toIso8601String(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'scans_count' => $this->scans_count,
            'checkpoints_total' => $this->checkpoints_total,
            'has_anomaly' => $scans->contains(fn (PatrolScan $scan): bool => $scan->is_anomaly),
            'employee' => $this->whenLoaded('employee', fn (): array => [
                'id' => $this->employee->id,
                'name' => $this->employee->name,
                'nip' => $this->employee->nip,
            ]),
            'area' => $this->area?->name,
            'shift' => $this->shift?->name,
            'checkpoints' => $visible->values()->map(function (PatrolCheckpoint $checkpoint) use ($scans): array {
                /** @var PatrolScan|null $scan */
                $scan = $scans->get($checkpoint->id);

                return [
                    'id' => $checkpoint->id,
                    'name' => $checkpoint->name,
                    'sort_order' => $checkpoint->sort_order,
                    'scan' => $scan ? [
                        'id' => $scan->id,
                        'scanned_at' => $scan->scanned_at->toIso8601String(),
                        'note' => $scan->note,
                        'is_anomaly' => $scan->is_anomaly,
                        'distance_m' => $scan->distance_m,
                        'photo_url' => $scan->photo_path ? route('api.v1.patrol.scans.photo', $scan->id) : null,
                    ] : null,
                ];
            })->all(),
        ];
    }
}
