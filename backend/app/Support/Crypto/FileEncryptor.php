<?php

namespace App\Support\Crypto;

use Illuminate\Support\Facades\Storage;

/**
 * Enkripsi (atau enkripsi ulang setelah rotasi kunci) semua file privat perusahaan yang aktif.
 * Aman dijalankan berulang: file yang sudah memakai kunci saat ini dilewati.
 */
class FileEncryptor
{
    /** @var list<string> */
    public const DIRECTORIES = ['attendance', 'employees/photos', 'requests'];

    public function __construct(private readonly EncryptedFiles $files) {}

    /**
     * @return int jumlah file yang ditulis ulang
     */
    public function process(string $disk = EncryptedFiles::DISK): int
    {
        $changed = 0;
        foreach (self::DIRECTORIES as $directory) {
            foreach (Storage::disk($disk)->allFiles($directory) as $path) {
                if ($this->files->encryptExisting($path, $disk)) {
                    $changed++;
                }
            }
        }

        return $changed;
    }
}
