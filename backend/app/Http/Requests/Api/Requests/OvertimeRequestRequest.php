<?php

namespace App\Http\Requests\Api\Requests;

use App\Domain\Requests\RequestAttachmentService;
use Illuminate\Foundation\Http\FormRequest;

class OvertimeRequestRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'work_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'day_type' => ['nullable', 'in:workday,rest_day,holiday'],
            'reason' => ['required', 'string', 'max:1000'],
            'attachment' => ['nullable', ...RequestAttachmentService::rules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_date.required' => 'Tanggal lembur wajib diisi.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'start_time.date_format' => 'Format jam mulai HH:MM.',
            'end_time.date_format' => 'Format jam selesai HH:MM.',
            'reason.required' => 'Uraian pekerjaan lembur wajib diisi.',
            'attachment.mimes' => 'Lampiran harus foto (JPG/PNG) atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ];
    }
}
