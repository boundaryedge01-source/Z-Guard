<?php

namespace App\Domain\Attendance;

use App\Models\Employee;
use App\Support\Crypto\EncryptedFiles;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\ImageManager;
use Intervention\Image\Typography\FontFactory;

class AttendancePhotoService
{
    public const DISK = EncryptedFiles::DISK;

    public function __construct(private readonly EncryptedFiles $files) {}

    private const MAX_SIZE = 720;

    private const JPEG_QUALITY = 70;

    /**
     * Kecilkan foto (selfie absen atau foto titik patroli), beri watermark nama, waktu, dan koordinat, lalu simpan
     * terenkripsi (AES-256-GCM) ke disk privat. Jenis: in, out, atau patrol.
     *
     * @return string path file di disk privat
     */
    public function store(UploadedFile $photo, Employee $employee, CarbonImmutable $takenAt, float $lat, float $lng, string $type): string
    {
        // Foto patroli disimpan terpisah dari foto absen.
        $folder = $type === 'patrol' ? 'patrol' : 'attendance';
        $path = sprintf('%s/%s/%s-%s.jpg', $folder, $takenAt->format('Y/m'), $type, Str::uuid());

        // Tanpa ekstensi GD (mis. Vercel): selfie disimpan apa adanya, tetap terenkripsi. Waktu dan koordinat
        // tetap tercatat di data absensi dan tampil di web admin.
        if (! config('zguard.image_processing')) {
            $this->files->put($path, (string) file_get_contents($photo->getRealPath()), self::DISK);

            return $path;
        }

        $image = ImageManager::usingDriver(Driver::class)
            ->decodePath($photo->getRealPath())
            ->scaleDown(self::MAX_SIZE, self::MAX_SIZE);

        $bandHeight = 64;
        $width = $image->width();
        $height = $image->height();

        $image->drawRectangle(function (RectangleFactory $rectangle) use ($width, $bandHeight, $height): void {
            $rectangle->at(0, $height - $bandHeight);
            $rectangle->size($width, $bandHeight);
            $rectangle->background('rgba(0, 0, 0, 0.55)');
        });

        $label = match ($type) {
            'in' => 'ABSEN MASUK',
            'out' => 'ABSEN PULANG',
            default => 'PATROLI',
        };
        $lines = [
            sprintf('%s  %s (%s)', $label, $employee->name, $employee->nip),
            sprintf('%s WIB  |  %.6f, %.6f', $takenAt->format('d-m-Y H:i:s'), $lat, $lng),
        ];

        foreach ($lines as $index => $line) {
            $image->text($line, 12, $height - $bandHeight + 24 + ($index * 24), function (FontFactory $font): void {
                $font->filename(resource_path('fonts/DejaVuSans.ttf'));
                $font->size(15);
                $font->color('ffffff');
            });
        }

        $this->files->put($path, (string) $image->encodeUsingMediaType('image/jpeg', quality: self::JPEG_QUALITY), self::DISK);

        return $path;
    }
}
