<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'shift_id' => [$this->routeIs('api.v1.attendances.check-in') ? 'required' : 'nullable', 'integer', 'exists:shifts,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_mock_location' => ['nullable', 'boolean'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
            'device_info' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shift_id.required' => 'Pilih shift kerja terlebih dahulu.',
            'latitude.required' => 'Lokasi GPS tidak terbaca.',
            'longitude.required' => 'Lokasi GPS tidak terbaca.',
            'photo.required' => 'Foto selfie wajib diambil.',
            'photo.image' => 'File foto tidak valid.',
        ];
    }
}
