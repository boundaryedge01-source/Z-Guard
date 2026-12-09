<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportFileUploads\FilePreviewController;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;

/**
 * Multi-tenant: satu kode, database & subdomain terpisah per perusahaan penyewa.
 */
class TenancyServiceProvider extends ServiceProvider
{
    /**
     * Middleware identifikasi tenant untuk route yang dipakai bersama domain pusat & tenant (mis. Livewire).
     *
     * @var list<string>
     */
    public const UNIVERSAL_MIDDLEWARE = ['universal', InitializeTenancyByDomainOrSubdomain::class];

    /**
     * @return array<class-string, list<mixed>>
     */
    public function events(): array
    {
        return [
            Events\TenantCreated::class => [
                JobPipeline::make([
                    Jobs\CreateDatabase::class,
                    Jobs\MigrateDatabase::class,
                    Jobs\SeedDatabase::class,
                ])->send(fn (Events\TenantCreated $event) => $event->tenant)->shouldBeQueued(false),
            ],
            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(fn (Events\TenantDeleted $event) => $event->tenant)->shouldBeQueued(false),
            ],
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],
            Events\TenancyBootstrapped::class => [
                fn (Events\TenancyBootstrapped $event) => $this->usePermissionCacheKey(
                    config('permission.cache.key').'.tenant.'.$event->tenancy->tenant->getTenantKey(),
                ),
            ],
            Events\RevertedToCentralContext::class => [
                fn () => $this->usePermissionCacheKey(config('permission.cache.key')),
            ],
        ];
    }

    public function boot(): void
    {
        $this->bootEvents();
        $this->mapRoutes();
        $this->makeTenancyMiddlewareHighestPriority();
        $this->makeLivewireTenantAware();
        $this->makeLocalFileServingTenantAware();
    }

    protected function bootEvents(): void
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    /**
     * Cache permission spatie dipisah per tenant karena store cache berada di database pusat.
     */
    protected function usePermissionCacheKey(string $key): void
    {
        $registrar = $this->app->make(PermissionRegistrar::class);
        $registrar->cacheKey = $key;
        $registrar->clearPermissionsCollection();
    }

    protected function mapRoutes(): void
    {
        $this->app->booted(function (): void {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::group([], base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority(): void
    {
        $tenancyMiddleware = [
            Middleware\PreventAccessFromCentralDomains::class,
            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $this->app[Kernel::class]->prependToMiddlewarePriority($middleware);
        }
    }

    /**
     * Request Livewire (update, upload, preview) harus mengenali tenant sebelum sesi dibuka,
     * tetapi tetap berjalan di domain pusat untuk panel pemilik.
     */
    protected function makeLivewireTenantAware(): void
    {
        Livewire::setUpdateRoute(fn (array $handle, string $path) => Route::post($path, $handle)
            ->middleware(['web', ...self::UNIVERSAL_MIDDLEWARE]));

        FileUploadController::$defaultMiddleware = ['web', ...self::UNIVERSAL_MIDDLEWARE];
        FilePreviewController::$middleware = ['web', ...self::UNIVERSAL_MIDDLEWARE];
    }

    /**
     * Route bawaan Laravel `storage.local` (URL sementara disk privat) harus membaca disk milik tenant.
     */
    protected function makeLocalFileServingTenantAware(): void
    {
        $this->app->booted(function (): void {
            $routes = Route::getRoutes();
            $routes->refreshNameLookups();

            $routes->getByName('storage.local')?->middleware(self::UNIVERSAL_MIDDLEWARE);
        });
    }
}
