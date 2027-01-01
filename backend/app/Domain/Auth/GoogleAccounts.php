<?php

namespace App\Domain\Auth;

use App\Models\Owner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Mencocokkan akun Google dengan akun ALTERA, dan kode sekali pakai untuk aplikasi HP.
 */
class GoogleAccounts
{
    private const APP_CODE_MINUTES = 2;

    /**
     * Pegawai/admin perusahaan: pertama lewat sambungan (google_sub), lalu email terverifikasi yang sama persis
     * dengan email akun (akun admin punya email). Sambungan disimpan saat cocok pertama kali.
     */
    public function findUser(GoogleIdentity $identity): ?User
    {
        return $this->find(User::query(), $identity);
    }

    public function findOwner(GoogleIdentity $identity): ?Owner
    {
        return $this->find(Owner::query(), $identity);
    }

    /**
     * @template TModel of User|Owner
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    private function find(Builder $query, GoogleIdentity $identity): ?Model
    {
        $linked = (clone $query)->where('google_sub', $identity->sub)->first();
        if ($linked !== null) {
            return $linked;
        }

        $email = $identity->verifiedEmail();
        if ($email === null) {
            return null;
        }

        $match = (clone $query)->whereRaw('lower(email) = ?', [$email])->whereNull('google_sub')->first();
        $match?->linkGoogle($identity->sub, $identity->email);

        return $match;
    }

    /**
     * Akun Google ini sudah tersambung ke akun lain?
     */
    public function linkedElsewhere(User|Owner $account, GoogleIdentity $identity): bool
    {
        return $account->newQuery()
            ->where('google_sub', $identity->sub)
            ->whereKeyNot($account->getKey())
            ->exists();
    }

    /**
     * Kode sekali pakai yang dibawa tautan balik ke aplikasi, terikat ke code_challenge PKCE aplikasi itu.
     */
    public function issueAppCode(User $user, string $codeChallenge): string
    {
        $code = Str::random(48);
        Cache::put($this->appCodeKey($code), [
            'user_id' => $user->getKey(),
            'challenge' => $codeChallenge,
        ], now()->addMinutes(self::APP_CODE_MINUTES));

        return $code;
    }

    public function redeemAppCode(string $code, string $verifier): ?User
    {
        $pending = Cache::pull($this->appCodeKey($code));
        if (! is_array($pending)) {
            return null;
        }

        $expected = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (! hash_equals($pending['challenge'], $expected)) {
            return null;
        }

        return User::query()->find($pending['user_id']);
    }

    private function appCodeKey(string $code): string
    {
        return 'google-app-code:'.(tenant()?->getTenantKey() ?? 'central').':'.hash('sha256', $code);
    }
}
