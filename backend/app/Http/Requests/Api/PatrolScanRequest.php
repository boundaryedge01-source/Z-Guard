<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class PatrolScanRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_mock_location' => ['nullable', 'boolean'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
            'is_anomaly' => ['nullable', 'boolean'],
            'note' => ['nullable', 'required_if_accepted:is_anomaly', 'string', 'max:1000'],
            'device_info' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'QR titik patroli belum terbaca.',
            'latitude.required' => 'Lokasi GPS tidak terbaca.',
            'longitude.required' => 'Lokasi GPS tidak terbaca.',
            'photo.required' => 'Foto titik patroli wajib diambil.',
            'photo.image' => 'File foto tidak valid.',
            'note.required_if_accepted' => 'Tuliskan kejanggalan yang Anda temukan.',
        ];
    }
}
