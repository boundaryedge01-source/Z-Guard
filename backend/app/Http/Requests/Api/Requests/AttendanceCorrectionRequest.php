<?php

namespace App\Http\Requests\Api\Requests;

use App\Domain\Requests\RequestAttachmentService;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceCorrectionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'work_date' => ['required', 'date_format:Y-m-d'],
            'requested_status' => ['required', 'in:hadir,libur'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'requested_check_in' => ['nullable', 'date_format:H:i'],
            'requested_check_out' => ['nullable', 'date_format:H:i'],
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
            'work_date.required' => 'Tanggal yang dikoreksi wajib diisi.',
            'requested_status.required' => 'Pilih status yang benar.',
            'requested_status.in' => 'Koreksi hanya untuk status Hadir atau Libur. Untuk izin/sakit/cuti gunakan pengajuan izin.',
            'requested_check_in.date_format' => 'Format jam masuk HH:MM.',
            'requested_check_out.date_format' => 'Format jam pulang HH:MM.',
            'reason.required' => 'Alasan koreksi wajib diisi.',
            'attachment.mimes' => 'Lampiran harus foto (JPG/PNG) atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ];
    }
}
