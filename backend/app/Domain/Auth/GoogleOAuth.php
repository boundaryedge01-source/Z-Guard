<?php

namespace App\Domain\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Lanjutkan dengan Google" lewat OAuth 2.0 / OpenID Connect (klien Web, alur authorization code).
 *
 * id_token diterima langsung dari endpoint token Google lewat TLS, jadi cukup diperiksa isinya
 * (iss, aud, exp, sub) tanpa memverifikasi tanda tangan (OpenID Connect Core 3.1.3.7 butir 6).
 */
class GoogleOAuth
{
    public const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public static function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirectUri(): string
    {
        return url('/auth/google/callback');
    }

    /**
     * URL halaman pilih akun Google. Status alur disimpan 10 menit dengan kunci acak sekali pakai ("state").
     *
     * @param  array<string, mixed>  $context
     */
    public function authorizeUrl(string $mode, array $context = []): string
    {
        $state = Str::random(48);
        Cache::put($this->stateKey($state), [
            'mode' => $mode,
            'context' => $context,
            'tenant' => $this->tenantKey(),
        ], now()->addMinutes(10));

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Selesaikan callback Google.
     *
     * @return array{mode: string, context: array<string, mixed>, identity: GoogleIdentity}
     *
     * @throws GoogleAuthException
     */
    public function complete(Request $request): array
    {
        $state = (string) $request->query('state', '');
        $flow = $state !== '' ? Cache::pull($this->stateKey($state)) : null;
        if (! is_array($flow) || ($flow['tenant'] ?? null) !== $this->tenantKey()) {
            throw new GoogleAuthException('state', 'Sesi login Google sudah kedaluwarsa. Ulangi dari awal.');
        }

        /** @var string $mode */
        $mode = $flow['mode'];
        /** @var array<string, mixed> $context */
        $context = $flow['context'];

        if ($request->filled('error') || ! $request->filled('code')) {
            throw new GoogleAuthException('cancelled', 'Login Google dibatalkan.', $mode, $context);
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
                'code' => (string) $request->query('code'),
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);
        } catch (Throwable) {
            throw new GoogleAuthException('google_error', 'Google tidak bisa dihubungi. Coba lagi sebentar lagi.', $mode, $context);
        }

        $idToken = $response->json('id_token');
        if (! $response->successful() || ! is_string($idToken)) {
            throw new GoogleAuthException('google_error', 'Google menolak login ini. Coba lagi.', $mode, $context);
        }

        $claims = $this->claims($idToken);
        $valid = $claims !== null
            && in_array($claims['iss'] ?? null, self::ISSUERS, true)
            && ($claims['aud'] ?? null) === config('services.google.client_id')
            && is_numeric($claims['exp'] ?? null) && (int) $claims['exp'] >= now()->subMinute()->timestamp
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== '';
        if (! $valid) {
            throw new GoogleAuthException('invalid_token', 'Jawaban Google tidak valid. Coba lagi.', $mode, $context);
        }

        return [
            'mode' => $mode,
            'context' => $context,
            'identity' => new GoogleIdentity(
                sub: $claims['sub'],
                email: is_string($claims['email'] ?? null) ? $claims['email'] : null,
                emailVerified: ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? null) === 'true',
            ),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function claims(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : null;
    }

    private function stateKey(string $state): string
    {
        return 'google-oauth:state:'.hash('sha256', $state);
    }

    private function tenantKey(): ?string
    {
        $tenant = tenant();

        return $tenant === null ? null : (string) $tenant->getTenantKey();
    }
}
