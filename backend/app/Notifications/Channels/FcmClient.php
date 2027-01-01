<?php

namespace App\Notifications\Channels;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pengirim pesan Firebase Cloud Messaging lewat HTTP v1 memakai service account (JWT RS256 via openssl).
 */
class FcmClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function isConfigured(): bool
    {
        return filled(config('services.fcm.project_id')) && filled(config('services.fcm.credentials'));
    }

    /**
     * Kirim ke satu token perangkat.
     *
     * @param  array<string, string>  $data
     * @return bool false bila token sudah tidak berlaku dan sebaiknya dihapus
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): bool
    {
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(10)
            ->post(sprintf('https://fcm.googleapis.com/v1/projects/%s/messages:send', config('services.fcm.project_id')), [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map('strval', $data),
                    // Kanal "laporan" dibuat aplikasi HP (penting, bersuara); HP lama jatuh ke kanal bawaan.
                    'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'laporan']],
                ],
            ]);

        if ($response->successful()) {
            return true;
        }

        $errorCode = $response->json('error.details.0.errorCode') ?? $response->json('error.status');
        if (in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true)) {
            return false;
        }

        Log::warning('FCM gagal mengirim notifikasi.', ['status' => $response->status(), 'error' => $errorCode]);

        return true;
    }

    private function accessToken(): string
    {
        $credentials = $this->credentials();

        return Cache::remember('fcm.access_token.'.md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials): string {
            $response = Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->signedJwt($credentials),
            ]);

            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new RuntimeException('Gagal mengambil access token FCM: '.$response->status());
            }

            return $response->json('access_token');
        });
    }

    /**
     * @param  array{client_email: string, private_key: string}  $credentials
     */
    private function signedJwt(array $credentials): string
    {
        $now = time();
        $segments = [
            $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];

        $signature = '';
        if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Private key service account FCM tidak valid.');
        }
        $segments[] = $this->base64Url($signature);

        return implode('.', $segments);
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private function credentials(): array
    {
        $raw = (string) config('services.fcm.credentials');
        $json = str_starts_with(ltrim($raw), '{') ? $raw : (is_file($raw) ? file_get_contents($raw) : '');
        $credentials = json_decode((string) $json, true);

        if (! is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            throw new RuntimeException('FCM_CREDENTIALS harus berisi path atau isi JSON service account Firebase.');
        }

        return $credentials;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
