<?php

namespace App\Domain\Auth;

use App\Models\Owner;
use App\Models\Tenant;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

/**
 * Kode 2FA (Google Authenticator) di luar halaman Filament: aplikasi HP dan login Google.
 * Rahasia yang dipakai sama dengan panel web, jadi satu entri di Google Authenticator cukup untuk keduanya.
 */
class TwoFactorCodes
{
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function provider(): AppAuthentication
    {
        return AppAuthentication::make()->recoverable()->recoveryCodeCount(self::RECOVERY_CODE_COUNT);
    }

    /**
     * Terima kode 6 angka (sekali pakai per periode) atau kode pemulihan (hangus setelah dipakai).
     */
    public function verify(User|Owner $user, #[SensitiveParameter] string $code): bool
    {
        $secret = $user->getAppAuthenticationSecret();
        if (blank($secret)) {
            return false;
        }

        $code = trim($code);
        $digits = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $digits) === 1) {
            return $this->provider()->verifyCode($digits, $secret, shouldPreventCodeReuse: true);
        }

        return $code !== '' && $this->provider()->verifyRecoveryCode($code, $user);
    }

    /**
     * Rahasia baru yang belum aktif sampai dikonfirmasi dengan kode dari aplikasi autentikator.
     *
     * @return array{secret: string, otpauth_url: string, qr: list<string>}
     */
    public function startSetup(User $user): array
    {
        $secret = $this->provider()->generateSecret();
        Cache::put($this->pendingKey($user), $secret, now()->addMinutes(15));
        $url = $this->google2fa->getQRCodeUrl($this->issuer(), $user->getAppAuthenticationHolderName(), $secret);

        return [
            'secret' => $secret,
            'otpauth_url' => $url,
            'qr' => $this->qrRows($url),
        ];
    }

    /**
     * Kode QR sebagai baris "1"/"0" (1 = kotak gelap), digambar sendiri oleh aplikasi tanpa pustaka gambar.
     *
     * @return list<string>
     */
    public function qrRows(string $text): array
    {
        $matrix = (new QRCode(new QROptions(['addQuietzone' => false])))
            ->addByteSegment($text)
            ->getQRMatrix()
            ->getMatrix(true);

        return array_values(array_map(
            fn (array $row): string => implode('', array_map(fn (bool $dark): string => $dark ? '1' : '0', $row)),
            $matrix,
        ));
    }

    /**
     * Aktifkan 2FA bila kode cocok dengan rahasia yang sedang dipasang; balas kode pemulihan (hanya sekali ditampilkan).
     *
     * @return list<string>|null
     */
    public function confirmSetup(User $user, #[SensitiveParameter] string $code): ?array
    {
        $secret = Cache::get($this->pendingKey($user));
        $digits = preg_replace('/\s+/', '', $code) ?? '';
        if (! is_string($secret) || preg_match('/^\d{6}$/', $digits) !== 1
            || ! $this->provider()->verifyCode($digits, $secret, shouldPreventCodeReuse: true)) {
            return null;
        }

        Cache::forget($this->pendingKey($user));
        $provider = $this->provider();
        $recoveryCodes = $provider->generateRecoveryCodes();
        $provider->saveRecoveryCodes($user, $recoveryCodes);
        $provider->saveSecret($user, $secret);

        return array_values($recoveryCodes);
    }

    public function issuer(): string
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant->brandName() : (string) config('app.name');
    }

    private function pendingKey(User $user): string
    {
        return 'app-2fa-setup:'.(tenant()?->getTenantKey() ?? 'central').':'.$user->getKey();
    }
}
