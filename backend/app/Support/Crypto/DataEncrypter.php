<?php

namespace App\Support\Crypto;

use Illuminate\Contracts\Encryption\Encrypter as EncrypterContract;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Encryption\Encrypter;

/**
 * Encrypter AES-256-GCM untuk kolom sensitif (cast "encrypted" Eloquent dan App\Casts\Encrypted).
 * Kunci dipilih sesuai perusahaan yang sedang aktif saat dipakai, jadi aman untuk request, queue,
 * dan perintah tenants:run tanpa perlu diatur ulang.
 */
class DataEncrypter implements EncrypterContract, StringEncrypter
{
    public const CIPHER = 'aes-256-gcm';

    /** @var array<string, Encrypter> */
    private array $encrypters = [];

    public function __construct(private readonly KeyRing $keys) {}

    public function forScope(?string $scope = null): Encrypter
    {
        $scope ??= $this->keys->currentScope();
        $cacheKey = $this->keys->fingerprint().'|'.$scope;

        return $this->encrypters[$cacheKey] ??= (new Encrypter($this->keys->key(KeyRing::PURPOSE_COLUMNS, $scope), self::CIPHER))
            ->previousKeys($this->keys->previousKeys(KeyRing::PURPOSE_COLUMNS, $scope));
    }

    public function encrypt(#[\SensitiveParameter] $value, $serialize = true): string
    {
        return $this->forScope()->encrypt($value, $serialize);
    }

    public function decrypt($payload, $unserialize = true): mixed
    {
        return $this->forScope()->decrypt($payload, $unserialize);
    }

    public function encryptString(#[\SensitiveParameter] $value): string
    {
        return $this->forScope()->encryptString($value);
    }

    public function decryptString($payload): string
    {
        return $this->forScope()->decryptString($payload);
    }

    /**
     * Apakah nilai ini ciphertext dari encrypter ini (dipakai migrasi agar tidak mengenkripsi dua kali).
     */
    public function isEncrypted(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        try {
            $this->decryptString($value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Apakah ciphertext ini dibuat dengan kunci lama (perlu dienkripsi ulang saat rotasi).
     */
    public function usesPreviousKey(string $payload): bool
    {
        $current = new Encrypter($this->keys->key(KeyRing::PURPOSE_COLUMNS), self::CIPHER);

        try {
            $current->decryptString($payload);

            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    public function getKey(): string
    {
        return $this->forScope()->getKey();
    }

    /**
     * @return array<int, string>
     */
    public function getAllKeys(): array
    {
        return $this->forScope()->getAllKeys();
    }

    /**
     * @return array<int, string>
     */
    public function getPreviousKeys(): array
    {
        return $this->forScope()->getPreviousKeys();
    }
}
