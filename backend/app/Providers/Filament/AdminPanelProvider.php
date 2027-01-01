<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\GoogleTwoFactorChallenge;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Http\Middleware\EnsureTenantIsAccessible;
use App\Http\Middleware\RequirePanelMultiFactorAuthentication;
use App\Models\Tenant;
use App\Support\BrandPalette;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(EditProfile::class, isSimple: false)
            ->routes(fn () => Route::get('google-2fa', GoogleTwoFactorChallenge::class)->name('auth.google-2fa'))
            // 2FA aplikasi autentikator (TOTP) wajib; dicek per permintaan oleh middleware sendiri.
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequirePanelMultiFactorAuthentication::class)
            ->brandName(fn (): string => self::currentTenant()?->brandName() ?? config('app.name'))
            ->brandLogo(fn (): ?string => self::currentTenant()?->logoUrl())
            ->brandLogoHeight('2.25rem')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // Tema ALTERA hanya dirancang terang (lihat docs/DESIGN.md); tanpa ini panel ikut mode gelap
            // perangkat dan warnanya kacau (kartu navy, teks menu pudar, tabel laporan tak terbaca).
            ->darkMode(false)
            ->font('IBM Plex Sans', url: asset('fonts/plex/plex.css'), provider: LocalFontProvider::class)
            ->assets([Css::make('zguard-panel', resource_path('css/zguard-panel.css'))])
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => view('filament.google-login-button')->render().view('filament.privacy-link')->render())
            ->colors(fn (): array => [
                'primary' => BrandPalette::from(self::currentTenant()?->primaryColor() ?? Tenant::DEFAULT_PRIMARY_COLOR),
                'gray' => Color::Slate,
                'info' => Color::Slate,
                'success' => BrandPalette::from('#15803D'),
                'warning' => BrandPalette::from('#B45309'),
                'danger' => BrandPalette::from('#B91C1C'),
            ])
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->navigationGroups([
                NavigationGroup::make('Absensi'),
                NavigationGroup::make('Patroli'),
                NavigationGroup::make('Laporan Pos'),
                NavigationGroup::make('Pengajuan'),
                NavigationGroup::make('Penggajian'),
                NavigationGroup::make('Keuangan'),
                NavigationGroup::make('Aset'),
                NavigationGroup::make('Kepegawaian'),
                NavigationGroup::make('Master Data'),
                NavigationGroup::make('Pengaturan'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                InitializeTenancyByDomainOrSubdomain::class,
                PreventAccessFromCentralDomains::class,
                EnsureTenantIsAccessible::class,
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

    /**
     * Panel admin selalu berjalan di domain tenant; nama, logo, dan warna mengikuti tenant.
     */
    private static function currentTenant(): ?Tenant
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant : null;
    }
}
