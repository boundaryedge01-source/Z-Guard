<?php

namespace App\Http\Requests\Api\Requests;

use App\Domain\Requests\RequestAttachmentService;
use Illuminate\Foundation\Http\FormRequest;

class LoanRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'tenor_months' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:2000'],
            'attachment' => ['nullable', ...RequestAttachmentService::rules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal kasbon wajib diisi.',
            'amount.integer' => 'Nominal kasbon harus berupa angka rupiah.',
            'tenor_months.required' => 'Lama cicilan wajib diisi.',
            'reason.required' => 'Keperluan kasbon wajib diisi.',
            'attachment.mimes' => 'Lampiran harus foto (JPG/PNG) atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ];
    }
}
