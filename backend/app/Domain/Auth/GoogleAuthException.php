<?php

namespace App\Domain\Auth;

use RuntimeException;

/**
 * Login Google gagal. Membawa mode dan konteks alur (bila sudah diketahui) agar pengguna dikembalikan
 * ke tempat yang benar: halaman login web atau aplikasi HP.
 */
class GoogleAuthException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly ?string $mode = null,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }
}
