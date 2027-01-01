<?php

namespace App\Http\Requests\Api\Requests;

use App\Domain\Requests\RequestAttachmentService;
use Illuminate\Foundation\Http\FormRequest;

class SupplyRequestRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'item_name' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'unit' => ['nullable', 'string', 'max:20'],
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
            'item_name.required' => 'Nama barang wajib diisi.',
            'quantity.required' => 'Jumlah barang wajib diisi.',
            'quantity.min' => 'Jumlah minimal 1.',
            'reason.required' => 'Tuliskan untuk apa barang ini dibutuhkan.',
            'attachment.mimes' => 'Lampiran harus foto (JPG/PNG) atau PDF.',
            'attachment.max' => 'Ukuran lampiran terlalu besar.',
        ];
    }
}
