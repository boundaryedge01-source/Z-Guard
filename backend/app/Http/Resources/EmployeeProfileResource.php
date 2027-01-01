<?php

namespace App\Http\Resources;

use App\Enums\Module;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nip' => $this->nip,
            'name' => $this->name,
            'call_name' => $this->call_name,
            'photo_url' => $this->photo_path ? route('api.v1.me.photo.show') : null,
            'position' => $this->position?->name,
            'department' => $this->department?->name,
            'branch' => $this->branch?->name,
            'area' => $this->area ? [
                'id' => $this->area->id,
                'name' => $this->area->name,
                'address' => $this->area->address,
                'latitude' => $this->area->latitude,
                'longitude' => $this->area->longitude,
                'radius_m' => $this->area->radius_m,
            ] : null,
            'employment_status' => $this->employment_status?->label(),
            'join_date' => $this->join_date?->toDateString(),
            'contract_end' => $this->contract_end?->toDateString(),
            'phone' => $this->phone,
            'supervisor' => $this->supervisor ? [
                'name' => $this->supervisor->name,
                'phone' => $this->supervisor->phone,
            ] : null,
            // Modul opsional yang aktif; aplikasi menyembunyikan menu modul lain (gaji, kasbon, aset, resign).
            'modules' => Module::enabledValues(),
        ];
    }
}
