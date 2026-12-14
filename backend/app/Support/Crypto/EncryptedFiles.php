<?php

namespace App\Support\Crypto;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Isi file privat (selfie, foto profil, lampiran) dienkripsi AES-256-GCM sebelum ditulis ke disk.
 *
 * Format: "ZGE1" (4 byte) + nonce (12 byte) + tag GCM (16 byte) + ciphertext.
 * Kunci: sub-kunci "files" per perusahaan dari DATA_ENCRYPTION_KEY. File lama tanpa header
 * dibaca apa adanya (belum dienkripsi) sampai migrasi/rotasi mengenkripsinya.
 */
class EncryptedFiles
{
    public const DISK = 'local';

    public const HEADER = 'ZGE1';

    private const CIPHER = 'aes-256-gcm';

    private const NONCE_LENGTH = 12;

    private const TAG_LENGTH = 16;

    /** Masa berlaku tautan file untuk web admin. */
    public const URL_TTL_MINUTES = 10;

    public function __construct(private readonly KeyRing $keys) {}

    public function put(string $path, #[SensitiveParameter] string $contents, string $disk = self::DISK): void
    {
        $this->disk($disk)->put($path, $this->encrypt($contents));
    }

    public function putUploadedFile(UploadedFile $file, string $directory, string $name, string $disk = self::DISK): string
    {
        $path = trim($directory, '/').'/'.$name;
        $this->put($path, (string) file_get_contents($file->getRealPath()), $disk);

        return $path;
    }

    /**
     * Isi asli file, atau null bila file tidak ada.
     */
    public function get(?string $path, string $disk = self::DISK): ?string
    {
        if (blank($path) || ! $this->disk($disk)->exists($path)) {
            return null;
        }

        return $this->decrypt((string) $this->disk($disk)->get($path));
    }

    public function exists(?string $path, string $disk = self::DISK): bool
    {
        return filled($path) && $this->disk($disk)->exists($path);
    }

    /**
     * Enkripsi file yang sudah ada di disk (file lama atau hasil unggahan Filament).
     * Mengembalikan true bila file ditulis ulang. File yang sudah memakai kunci saat ini dilewati.
     */
    public function encryptExisting(string $path, string $disk = self::DISK): bool
    {
        if (! $this->disk($disk)->exists($path)) {
            return false;
        }

        $raw = (string) $this->disk($disk)->get($path);
        if ($this->isEncrypted($raw) && $this->decryptWith($raw, $this->keys->key(KeyRing::PURPOSE_FILES)) !== null) {
            return false;
        }

        $this->disk($disk)->put($path, $this->encrypt($this->decrypt($raw)));

        return true;
    }

    /**
     * Respons HTTP berisi file yang sudah didekripsi.
     */
    public function response(?string $path, ?string $downloadName = null, string $disk = self::DISK): Response
    {
        $contents = $this->get($path, $disk);
        abort_if($contents === null, 404);

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';
        $name = $downloadName ?? basename((string) $path);

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => 'inline; filename="'.addcslashes($name, '"\\').'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Tautan sementara bertanda tangan untuk menampilkan file di web admin (hanya untuk akun yang membuatnya).
     */
    public function temporaryUrl(?string $path): ?string
    {
        if (blank($path) || auth()->id() === null) {
            return null;
        }

        return URL::temporarySignedRoute('secure-files.show', now()->addMinutes(self::URL_TTL_MINUTES), [
            'path' => $path,
            'u' => auth()->id(),
        ]);
    }

    public function isEncrypted(string $raw): bool
    {
        return str_starts_with($raw, self::HEADER) && strlen($raw) >= strlen(self::HEADER) + self::NONCE_LENGTH + self::TAG_LENGTH;
    }

    public function encrypt(#[SensitiveParameter] string $contents): string
    {
        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt($contents, self::CIPHER, $this->keys->key(KeyRing::PURPOSE_FILES), OPENSSL_RAW_DATA, $nonce, $tag, self::HEADER, self::TAG_LENGTH);
        if ($ciphertext === false) {
            throw new RuntimeException('Gagal mengenkripsi file.');
        }

        return self::HEADER.$nonce.$tag.$ciphertext;
    }

    public function decrypt(string $raw): string
    {
        if (! $this->isEncrypted($raw)) {
            return $raw;
        }

        $keys = [$this->keys->key(KeyRing::PURPOSE_FILES), ...$this->keys->previousKeys(KeyRing::PURPOSE_FILES)];
        foreach ($keys as $key) {
            $plain = $this->decryptWith($raw, $key);
            if ($plain !== null) {
                return $plain;
            }
        }

        throw new RuntimeException('File tidak bisa didekripsi: kunci salah atau file rusak.');
    }

    private function decryptWith(string $raw, string $key): ?string
    {
        $offset = strlen(self::HEADER);
        $nonce = substr($raw, $offset, self::NONCE_LENGTH);
        $tag = substr($raw, $offset + self::NONCE_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, $offset + self::NONCE_LENGTH + self::TAG_LENGTH);

        $plain = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag, self::HEADER);

        return $plain === false ? null : $plain;
    }

    private function disk(string $disk): Filesystem
    {
        return Storage::disk($disk);
    }
}
