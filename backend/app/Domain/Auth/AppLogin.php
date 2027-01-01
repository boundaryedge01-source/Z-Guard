<?php

namespace App\Domain\Auth;

use App\Domain\Audit\AuditLogger;
use App\Http\Resources\EmployeeProfileResource;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Langkah akhir login aplikasi HP (NIP + password atau Google): langsung token, atau minta kode 2FA dulu.
 */
class AppLogin
{
    private const CHALLENGE_MINUTES = 5;

    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly TwoFactorCodes $codes,
        private readonly AuditLogger $audit,
    ) {}

    public static function canUseApp(User $user): bool
    {
        $user->loadMissing('employee');

        return $user->is_active && $user->employee !== null && $user->employee->is_active;
    }

    /**
     * @return array<string, mixed>
     */
    public function complete(User $user, string $device, string $method): array
    {
        if (! $user->hasTwoFactorEnabled()) {
            return $this->issue($user, $device, $method);
        }

        $challenge = Str::random(64);
        Cache::put($this->challengeKey($challenge), [
            'user_id' => $user->getKey(),
            'device' => $device,
            'method' => $method,
            'attempts' => 0,
        ], now()->addMinutes(self::CHALLENGE_MINUTES));

        return ['mfa_required' => true, 'challenge' => $challenge];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function verifyChallenge(string $challenge, #[SensitiveParameter] string $code): array
    {
        $key = $this->challengeKey($challenge);
        $pending = Cache::get($key);
        $user = is_array($pending) ? User::query()->find($pending['user_id']) : null;
        if ($user === null || ! self::canUseApp($user)) {
            Cache::forget($key);

            throw ValidationException::withMessages(['challenge' => 'Sesi masuk sudah habis. Masuk ulang.']);
        }

        if (! $this->codes->verify($user, $code)) {
            $attempts = $pending['attempts'] + 1;
            $this->audit->record('api.mfa_challenge_failed', context: ['attempt' => $attempts], actor: $user);
            if ($attempts >= self::MAX_ATTEMPTS) {
                Cache::forget($key);

                throw ValidationException::withMessages(['challenge' => 'Terlalu banyak kode salah. Masuk ulang.']);
            }
            Cache::put($key, [...$pending, 'attempts' => $attempts], now()->addMinutes(self::CHALLENGE_MINUTES));

            throw ValidationException::withMessages(['code' => 'Kode salah atau sudah dipakai. Coba kode terbaru.']);
        }

        Cache::forget($key);

        return $this->issue($user, $pending['device'], $pending['method']);
    }

    /**
     * @return array<string, mixed>
     */
    private function issue(User $user, string $device, string $method): array
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('api.login', context: ['device' => $device, 'method' => $method], actor: $user);
        $token = $user->createToken($device)->plainTextToken;

        return [
            'token' => $token,
            'employee' => new EmployeeProfileResource($user->employee->load(['position', 'department', 'branch', 'area', 'supervisor'])),
            'mfa_setup_required' => $user->requiresAppMfa() && ! $user->hasTwoFactorEnabled(),
        ];
    }

    private function challengeKey(string $challenge): string
    {
        return 'app-login-challenge:'.hash('sha256', $challenge);
    }
}
