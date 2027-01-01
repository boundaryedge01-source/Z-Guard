<?php

namespace App\Domain\Auth;

/**
 * Akun Google yang sudah diverifikasi dari id_token.
 */
final readonly class GoogleIdentity
{
    public function __construct(
        public string $sub,
        public ?string $email,
        public bool $emailVerified,
    ) {}

    /**
     * Email yang boleh dipakai untuk mencocokkan akun: hanya bila Google menyatakan sudah diverifikasi.
     */
    public function verifiedEmail(): ?string
    {
        return $this->emailVerified && filled($this->email) ? mb_strtolower($this->email) : null;
    }
}
