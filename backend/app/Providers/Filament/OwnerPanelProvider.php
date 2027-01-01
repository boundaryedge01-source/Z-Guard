<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\GoogleTwoFactorChallenge;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Http\Middleware\EnsureCentralDomain;
use App\Http\Middleware\RequirePanelMultiFactorAuthentication;
use App\Models\Tenant;
use App\Support\BrandPalette;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panel pemilik SaaS di domain pusat: kelola perusahaan penyewa, masa sewa, dan branding.
 */
class OwnerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('owner')
            ->path('owner')
            ->login()
            ->profile(EditProfile::class, isSimple: false)
            ->routes(fn () => Route::get('google-2fa', GoogleTwoFactorChallenge::class)->name('auth.google-2fa'))
            // 2FA aplikasi autentikator (TOTP) wajib; dicek per permintaan oleh middleware sendiri.
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequirePanelMultiFactorAuthentication::class)
            ->authGuard('owner')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => view('filament.google-login-button')->render())
            ->brandName(fn (): string => config('app.name').' · Pemilik')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // Tema ALTERA hanya dirancang terang (lihat docs/DESIGN.md); tanpa ini panel ikut mode gelap
            // perangkat dan warnanya kacau (kartu navy, teks menu pudar, tabel laporan tak terbaca).
            ->darkMode(false)
            ->font('IBM Plex Sans', url: asset('fonts/plex/plex.css'), provider: LocalFontProvider::class)
            ->assets([Css::make('zguard-panel', resource_path('css/zguard-panel.css'))])
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => view('filament.privacy-link')->render())
            ->colors([
                'primary' => BrandPalette::from(Tenant::DEFAULT_PRIMARY_COLOR),
                'gray' => Color::Slate,
                'info' => Color::Slate,
                'success' => BrandPalette::from('#15803D'),
                'warning' => BrandPalette::from('#B45309'),
                'danger' => BrandPalette::from('#B91C1C'),
            ])
            ->databaseNotifications(false)
            ->discoverResources(in: app_path('Filament/Owner/Resources'), for: 'App\Filament\Owner\Resources')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Owner/Widgets'), for: 'App\Filament\Owner\Widgets')
            ->middleware([
                EnsureCentralDomain::class,
            ], isPersistent: true)
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
