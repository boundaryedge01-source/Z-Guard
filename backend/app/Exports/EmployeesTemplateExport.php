<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Template kosong (dengan satu baris contoh) untuk import pegawai.
 */
class EmployeesTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @var list<string>
     */
    public const HEADINGS = [
        'nip', 'nama', 'nama_panggilan', 'jenis_kelamin', 'tanggal_lahir', 'no_hp', 'alamat',
        'nik', 'npwp', 'bpjs_kesehatan', 'bpjs_ketenagakerjaan',
        'kontak_darurat_nama', 'kontak_darurat_hubungan', 'kontak_darurat_hp',
        'kode_departemen', 'jabatan', 'cabang', 'area', 'nip_atasan', 'status',
        'tanggal_masuk', 'mulai_kontrak', 'akhir_kontrak', 'bank', 'no_rekening', 'nama_rekening', 'password',
    ];

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return self::HEADINGS;
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [[
            'A0999', 'Contoh Nama Pegawai', 'Contoh', 'L', '1995-08-17', '081234567890', 'Jl. Contoh No. 1',
            '3171011708950001', '12.345.678.9-012.000', '0001234567890', '12345678901',
            'Siti Contoh', 'Istri', '081298765432',
            'OPS', 'Anggota', 'Head Office Jakarta', 'Head Office', 'A0100', 'kontrak',
            '2026-01-02', '2026-01-02', '2026-12-31', 'BCA', '1234567890', 'Contoh Nama Pegawai', '',
        ]];
    }
}
