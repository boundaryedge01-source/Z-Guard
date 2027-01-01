<?php

namespace App\Domain\Reports;

use App\Support\Crypto\EncryptedFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Foto laporan pos dan balasannya, terenkripsi di disk privat tenant.
 */
class ReportPhotoStore
{
    public const DISK = EncryptedFiles::DISK;

    public function __construct(private readonly EncryptedFiles $files) {}

    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png', 'max:'.config('zguard.max_upload_kb')];
    }

    public function store(?UploadedFile $photo): ?string
    {
        if ($photo === null) {
            return null;
        }

        $extension = strtolower($photo->guessExtension() ?: 'jpg');
        $path = sprintf('reports/%s/%s.%s', now()->format('Y/m'), Str::uuid(), $extension);
        $this->files->put($path, (string) file_get_contents($photo->getRealPath()), self::DISK);

        return $path;
    }
}
