<?php

namespace App\Support\Crypto;

use RuntimeException;

/**
 * Sumber semua kunci data. Kunci induk (DATA_ENCRYPTION_KEY) tidak pernah dipakai langsung: setiap
 * keperluan dan setiap perusahaan mendapat sub-kunci sendiri lewat HKDF-SHA256.
 */
class KeyRing
{
    public const PURPOSE_COLUMNS = 'columns';

    public const PURPOSE_FILES = 'files';

    public const PURPOSE_BLIND_INDEX = 'blind-index';

    public const PURPOSE_AUDIT = 'audit';

    /** @var array<string, string> */
    private array $cache = [];

    /**
     * Cakupan kunci saat ini: perusahaan yang aktif, atau "central" untuk database pusat.
     */
    public function currentScope(): string
    {
        return tenancy()->initialized ? 'tenant:'.tenant()->getTenantKey() : 'central';
    }

    /**
     * Sub-kunci 32 byte (biner) dari kunci induk saat ini.
     */
    public function key(string $purpose, ?string $scope = null): string
    {
        return $this->derive($this->master(), $purpose, $scope ?? $this->currentScope());
    }

    /**
     * Sub-kunci dari kunci-kunci induk lama (untuk membaca data sebelum rotasi).
     *
     * @return list<string>
     */
    public function previousKeys(string $purpose, ?string $scope = null): array
    {
        $scope ??= $this->currentScope();

        return array_map(
            fn (string $master): string => $this->derive($master, $purpose, $scope),
            $this->previousMasters(),
        );
    }

    /**
     * Sidik kunci induk saat ini (bukan kunci itu sendiri), untuk menandai cache dan memeriksa konfigurasi.
     */
    public function fingerprint(): string
    {
        return substr(hash('sha256', 'zguard-fingerprint|'.$this->master()), 0, 16);
    }

    private function derive(string $master, string $purpose, string $scope): string
    {
        $cacheKey = hash('sha256', $master).'|'.$purpose.'|'.$scope;

        return $this->cache[$cacheKey] ??= hash_hkdf('sha256', $master, 32, "zguard|{$purpose}|v1|{$scope}");
    }

    private function master(): string
    {
        $raw = config('zguard.crypto.key');
        if (blank($raw)) {
            throw new RuntimeException('DATA_ENCRYPTION_KEY belum diisi di .env. Buat dengan: php artisan zguard:data-key');
        }

        return $this->decodeMaster((string) $raw);
    }

    /**
     * @return list<string>
     */
    private function previousMasters(): array
    {
        return array_map(fn (string $raw): string => $this->decodeMaster($raw), config('zguard.crypto.previous_keys', []));
    }

    private function decodeMaster(string $raw): string
    {
        $key = str_starts_with($raw, 'base64:') ? base64_decode(substr($raw, 7), true) : $raw;

        if (! is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('DATA_ENCRYPTION_KEY harus 32 byte (format base64:...). Buat dengan: php artisan zguard:data-key');
        }

        return $key;
    }
}
