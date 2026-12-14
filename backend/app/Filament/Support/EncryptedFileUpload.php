<?php

namespace App\Filament\Support;

use App\Support\Crypto\EncryptedFiles;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * FileUpload yang menyimpan isi file terenkripsi dan menampilkan pratinjau lewat tautan bertanda tangan.
 */
class EncryptedFileUpload
{
    public static function apply(FileUpload $upload): FileUpload
    {
        return $upload
            ->saveUploadedFileUsing(static function (BaseFileUpload $component, TemporaryUploadedFile $file): ?string {
                $path = $component->saveUploadedFile($file);
                if ($path !== null) {
                    app(EncryptedFiles::class)->encryptExisting($path, $component->getDiskName());
                }

                return $path;
            })
            ->getUploadedFileUsing(static function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                $files = app(EncryptedFiles::class);
                if (! $files->exists($file, $component->getDiskName())) {
                    return null;
                }

                return [
                    'name' => (is_array($storedFileNames) ? ($storedFileNames[$file] ?? null) : $storedFileNames) ?? basename($file),
                    'size' => 0,
                    'type' => match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
                        'jpg', 'jpeg' => 'image/jpeg',
                        'png' => 'image/png',
                        'webp' => 'image/webp',
                        'pdf' => 'application/pdf',
                        default => null,
                    },
                    'url' => $files->temporaryUrl($file),
                ];
            });
    }
}
