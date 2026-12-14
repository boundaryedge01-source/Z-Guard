<?php

use App\Support\Crypto\FileEncryptor;
use Illuminate\Database\Migrations\Migration;

/**
 * Enkripsi isi file privat yang sudah ada (selfie absen, foto pegawai, lampiran pengajuan).
 */
return new class extends Migration
{
    public function up(): void
    {
        app(FileEncryptor::class)->process();
    }

    public function down(): void
    {
        // Sengaja tidak mendekripsi kembali ke disk.
    }
};
