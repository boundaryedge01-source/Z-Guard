<?php

namespace App\Http\Controllers;

use App\Domain\Audit\AuditLogger;
use App\Domain\Auth\AppLogin;
use App\Domain\Auth\GoogleAccounts;
use App\Domain\Auth\GoogleAuthException;
use App\Domain\Auth\GoogleIdentity;
use App\Domain\Auth\GoogleOAuth;
use App\Models\Owner;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Lanjutkan dengan Google" untuk panel web (admin perusahaan dan pemilik) dan aplikasi HP.
 *
 * Satu callback untuk semua alur; jenis alurnya tersimpan bersama "state" di GoogleOAuth.
 */
class GoogleAuthController extends Controller
{
    /** Kunci sesi "login tertunda": Google sudah lolos, kode 2FA belum dimasukkan. */
    public const PENDING_SESSION_KEY = 'google_login_pending';

    private const MODE_ADMIN = 'admin';

    private const MODE_ADMIN_LINK = 'admin-link';

    private const MODE_OWNER = 'owner';

    private const MODE_OWNER_LINK = 'owner-link';

    private const MODE_APP_LOGIN = 'app-login';

    private const MODE_APP_LINK = 'app-link';

    public function __construct(
        private readonly GoogleOAuth $google,
        private readonly GoogleAccounts $accounts,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Tombol di halaman login panel. Domain perusahaan: panel admin; domain pusat: panel pemilik.
     */
    public function redirect(): RedirectResponse
    {
        $panel = $this->panelId();
        if (! GoogleOAuth::isConfigured()) {
            return $this->backToLogin($panel, 'Login Google belum diaktifkan.');
        }

        return redirect()->away($this->google->authorizeUrl($panel === 'owner' ? self::MODE_OWNER : self::MODE_ADMIN));
    }

    /**
     * Dari halaman Profil: sambungkan akun Google ke akun yang sedang masuk.
     */
    public function link(Request $request): RedirectResponse
    {
        $panel = $this->panelId();
        $account = Auth::guard($panel === 'owner' ? 'owner' : 'web')->user();
        if (! GoogleOAuth::isConfigured() || $account === null) {
            return redirect()->to($this->profileUrl($panel));
        }

        return redirect()->away($this->google->authorizeUrl(
            $panel === 'owner' ? self::MODE_OWNER_LINK : self::MODE_ADMIN_LINK,
            ['account_id' => $account->getKey()],
        ));
    }

    /**
     * Aplikasi HP membuka halaman ini di tab browser, membawa code_challenge PKCE dan skema tautan baliknya.
     */
    public function app(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scheme' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9+\-]*(\.[a-z0-9+\-]+)+$/'],
            'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9\-_]{43,128}$/'],
            'link' => ['nullable', 'string', 'max:100'],
        ]);

        if (! GoogleOAuth::isConfigured()) {
            return $this->toApp($data['scheme'], ['error' => 'not_configured']);
        }

        // Menyambungkan akun dari Profil: tiket sekali pakai dari API (POST me/google/link), bukan token login.
        $accountId = null;
        if (filled($data['link'] ?? null)) {
            $accountId = Cache::pull('google-link-ticket:'.hash('sha256', (string) $data['link']));
            if ($accountId === null) {
                return $this->toApp($data['scheme'], ['error' => 'expired']);
            }
        }

        return redirect()->away($this->google->authorizeUrl(
            $accountId === null ? self::MODE_APP_LOGIN : self::MODE_APP_LINK,
            ['scheme' => $data['scheme'], 'challenge' => $data['code_challenge'], 'account_id' => $accountId],
        ));
    }

    public function callback(Request $request): RedirectResponse
    {
        try {
            $result = $this->google->complete($request);
        } catch (GoogleAuthException $exception) {
            return $this->failed($exception);
        }

        ['mode' => $mode, 'context' => $context, 'identity' => $identity] = $result;

        return match ($mode) {
            self::MODE_ADMIN => $this->panelLogin('admin', $this->accounts->findUser($identity)),
            self::MODE_OWNER => $this->panelLogin('owner', $this->accounts->findOwner($identity)),
            self::MODE_ADMIN_LINK => $this->panelLink('admin', User::query()->find($context['account_id']), $identity),
            self::MODE_OWNER_LINK => $this->panelLink('owner', Owner::query()->find($context['account_id']), $identity),
            self::MODE_APP_LOGIN => $this->appLogin($context, $identity),
            self::MODE_APP_LINK => $this->appLink($context, $identity),
            default => abort(400),
        };
    }

    private function panelLogin(string $panelId, User|Owner|null $account): RedirectResponse
    {
        $panel = Filament::getPanel($panelId);
        if ($account === null) {
            return $this->backToLogin($panelId, $panelId === 'owner'
                ? 'Akun Google ini belum terdaftar sebagai pemilik.'
                : 'Akun Google ini belum tersambung. Masuk dengan email dan password, lalu hubungkan dari halaman Profil.');
        }

        if (! $account->is_active || ! $account->canAccessPanel($panel)) {
            return $this->backToLogin($panelId, 'Akun ini tidak punya akses ke panel ini.');
        }

        // Google tidak menggantikan 2FA: akun yang sudah memasang 2FA tetap diminta kodenya.
        if ($account->hasTwoFactorEnabled()) {
            session()->put(self::PENDING_SESSION_KEY, [
                'panel' => $panelId,
                'id' => $account->getKey(),
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]);

            return redirect()->to($panel->route('auth.google-2fa'));
        }

        Auth::guard($panel->getAuthGuard())->login($account);
        session()->regenerate();
        $this->audit->record('auth.google_login', $account, ['panel' => $panelId], actor: $account);

        return redirect()->intended($panel->getUrl());
    }

    private function panelLink(string $panelId, User|Owner|null $account, GoogleIdentity $identity): RedirectResponse
    {
        // Sesi yang sama harus masih masuk sebagai akun yang memulai, supaya tautan yang bocor tidak bisa dipakai.
        $current = Auth::guard($panelId === 'owner' ? 'owner' : 'web')->user();
        if ($account === null || $current === null || ! $current->is($account)) {
            return $this->backToLogin($panelId, 'Sesi sudah berakhir. Masuk lalu ulangi dari halaman Profil.');
        }

        if ($this->accounts->linkedElsewhere($account, $identity)) {
            Notification::make()->danger()->title('Akun Google ini sudah tersambung ke akun lain.')->send();

            return redirect()->to($this->profileUrl($panelId));
        }

        $account->linkGoogle($identity->sub, $identity->email);
        Notification::make()->success()->title('Akun Google tersambung.')
            ->body('Berikutnya Anda bisa masuk dengan tombol Lanjutkan dengan Google.')->send();

        return redirect()->to($this->profileUrl($panelId));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function appLogin(array $context, GoogleIdentity $identity): RedirectResponse
    {
        $user = $this->accounts->findUser($identity);
        if ($user === null) {
            return $this->toApp($context['scheme'], ['error' => 'not_linked']);
        }
        if (! AppLogin::canUseApp($user)) {
            return $this->toApp($context['scheme'], ['error' => 'inactive']);
        }

        return $this->toApp($context['scheme'], ['code' => $this->accounts->issueAppCode($user, $context['challenge'])]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function appLink(array $context, GoogleIdentity $identity): RedirectResponse
    {
        $user = User::query()->find($context['account_id']);
        if ($user === null) {
            return $this->toApp($context['scheme'], ['error' => 'expired']);
        }
        if ($this->accounts->linkedElsewhere($user, $identity)) {
            return $this->toApp($context['scheme'], ['error' => 'linked_elsewhere']);
        }

        // Sambungan baru disimpan setelah aplikasi menukar kode ini dengan token login pemiliknya sendiri.
        $code = Str::random(48);
        Cache::put('google-link-code:'.hash('sha256', $code), [
            'user_id' => $user->getKey(),
            'challenge' => $context['challenge'],
            'sub' => $identity->sub,
            'email' => $identity->email,
        ], now()->addMinutes(2));

        return $this->toApp($context['scheme'], ['link_code' => $code]);
    }

    private function failed(GoogleAuthException $exception): RedirectResponse
    {
        $scheme = $exception->context['scheme'] ?? null;
        if (is_string($scheme)) {
            return $this->toApp($scheme, ['error' => $exception->reason]);
        }

        $panel = in_array($exception->mode, [self::MODE_OWNER, self::MODE_OWNER_LINK], true) ? 'owner' : $this->panelId();

        return $this->backToLogin($panel, $exception->getMessage());
    }

    private function backToLogin(string $panelId, string $message): RedirectResponse
    {
        Notification::make()->danger()->title($message)->persistent()->send();

        return redirect()->to(Filament::getPanel($panelId)->getLoginUrl());
    }

    private function profileUrl(string $panelId): string
    {
        return Filament::getPanel($panelId)->getProfileUrl() ?? Filament::getPanel($panelId)->getUrl();
    }

    /**
     * @param  array<string, string>  $query
     */
    private function toApp(string $scheme, array $query): RedirectResponse
    {
        return redirect()->away($scheme.'://auth?'.http_build_query($query));
    }

    private function panelId(): string
    {
        return tenancy()->initialized ? 'admin' : 'owner';
    }
}
