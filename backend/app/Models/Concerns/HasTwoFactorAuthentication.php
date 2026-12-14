<?php

namespace App\Models\Concerns;

use App\Domain\Audit\AuditLogger;
use SensitiveParameter;

/**
 * Penyimpanan rahasia TOTP dan kode pemulihan untuk 2FA panel Filament.
 * Kolom dienkripsi (cast "encrypted") sehingga kebocoran database tidak membuka 2FA.
 */
trait HasTwoFactorAuthentication
{
    public function initializeHasTwoFactorAuthentication(): void
    {
        $this->mergeCasts([
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ]);

        $this->makeHidden(['app_authentication_secret', 'app_authentication_recovery_codes']);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill(['app_authentication_secret' => $secret])->save();
        app(AuditLogger::class)->record(filled($secret) ? 'auth.mfa_enabled' : 'auth.mfa_disabled', $this, actor: $this);
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email ?? $this->name;
    }

    /**
     * @return array<string>|null
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  array<string>|null  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }

    /**
     * Matikan 2FA (mis. HP hilang). Saat login berikutnya pengguna wajib memasang ulang.
     */
    public function resetTwoFactor(): void
    {
        $this->forceFill([
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ])->save();
        app(AuditLogger::class)->record('auth.mfa_reset', $this);
    }
}
