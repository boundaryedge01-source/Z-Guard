<?php

namespace App\Domain\Requests;

use App\Enums\RequestType;
use App\Support\Crypto\EncryptedFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lampiran pengajuan (surat dokter, undangan, dll.) di disk privat tenant, isinya terenkripsi.
 */
class RequestAttachmentService
{
    public const DISK = EncryptedFiles::DISK;

    public function __construct(private readonly EncryptedFiles $files) {}

    /**
     * Aturan validasi bersama: foto atau PDF, maksimal zguard.max_upload_kb (5 MB; 4 MB di Vercel).
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['file', 'mimes:jpg,jpeg,png,pdf', 'max:'.config('zguard.max_upload_kb')];
    }

    public function store(UploadedFile $file, RequestType $type): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $path = sprintf('requests/%s/%s/%s.%s', $type->value, now()->format('Y/m'), Str::uuid(), $extension);

        $this->files->put($path, (string) file_get_contents($file->getRealPath()), self::DISK);

        return $path;
    }

    /**
     * Simpan lampiran baru. Dari aplikasi berupa file unggahan; dari web admin berupa path yang sudah
     * disimpan komponen FileUpload. Lampiran lama dihapus bila diganti; null berarti tidak berubah.
     */
    public function persist(UploadedFile|string|null $attachment, ?string $oldPath, RequestType $type): ?string
    {
        if ($attachment === null || $attachment === '') {
            return $oldPath;
        }

        $path = $attachment instanceof UploadedFile ? $this->store($attachment, $type) : $attachment;
        if ($oldPath !== null && $oldPath !== $path) {
            $this->delete($oldPath);
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if (filled($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
