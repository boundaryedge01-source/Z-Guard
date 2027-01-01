<?php

namespace App\Models\Concerns;

use App\Domain\Audit\AuditLogger;

/**
 * Sambungan "Lanjutkan dengan Google". Kunci pencariannya google_sub (ID akun Google yang tetap);
 * alamat emailnya disimpan terenkripsi hanya untuk ditampilkan.
 */
trait HasGoogleAccount
{
    public function initializeHasGoogleAccount(): void
    {
        $this->mergeCasts(['google_email' => 'encrypted']);
        $this->makeHidden(['google_sub', 'google_email']);
    }

    public function hasGoogleLinked(): bool
    {
        return filled($this->google_sub);
    }

    public function linkGoogle(string $sub, ?string $email): void
    {
        $this->forceFill(['google_sub' => $sub, 'google_email' => $email])->save();
        app(AuditLogger::class)->record('auth.google_linked', $this, actor: $this);
    }

    public function unlinkGoogle(): void
    {
        $this->forceFill(['google_sub' => null, 'google_email' => null])->save();
        app(AuditLogger::class)->record('auth.google_unlinked', $this);
    }
}
