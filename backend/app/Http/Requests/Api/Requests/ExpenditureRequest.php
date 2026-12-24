<?php

namespace App\Http\Requests\Api\Requests;

use App\Domain\Requests\RequestAttachmentService;
use Illuminate\Foundation\Http\FormRequest;

class ExpenditureRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'expenditure_category_id' => ['required', 'integer'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.price' => ['required', 'integer', 'min:1'],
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
            'expenditure_category_id.required' => 'Pilih kategori pengeluaran.',
            'items.required' => 'Isi minimal satu barang/jasa.',
            'items.min' => 'Isi minimal satu barang/jasa.',
            'items.max' => 'Maksimal 50 baris barang/jasa per pengajuan.',
            'items.*.name.required' => 'Nama barang/jasa wajib diisi.',
            'items.*.qty.required' => 'Jumlah barang wajib diisi.',
            'items.*.qty.min' => 'Jumlah barang minimal 1.',
            'items.*.price.required' => 'Harga satuan wajib diisi.',
            'items.*.price.integer' => 'Harga satuan harus berupa angka rupiah.',
            'items.*.price.min' => 'Harga satuan minimal Rp1.',
            'reason.required' => 'Keperluan pengeluaran wajib diisi.',
            'attachment.mimes' => 'Lampiran harus foto (JPG/PNG) atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ];
    }
}
