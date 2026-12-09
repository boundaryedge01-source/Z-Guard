<?php

namespace Tests;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;

abstract class TestCase extends BaseTestCase
{
    public const TENANT_ID = 'test';

    public const TENANT_HOST = 'test.localhost';

    /**
     * Database tenant hasil migrasi yang disalin untuk setiap test (dibuat sekali per proses).
     */
    private static ?string $tenantTemplatePath = null;

    protected ?Tenant $tenant = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            $this->initializeTestTenant();
        }
    }

    protected function tearDown(): void
    {
        if ($this->app !== null && tenancy()->initialized) {
            tenancy()->end();
        }

        foreach (glob(database_path(config('tenancy.database.prefix').'*')) ?: [] as $path) {
            if ($path !== self::$tenantTemplatePath) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Semua test fitur berjalan di tenant "test" (test.localhost) dengan database SQLite sendiri.
     */
    protected function initializeTestTenant(): void
    {
        $tenant = Tenant::withoutEvents(fn (): Tenant => Tenant::create(['id' => self::TENANT_ID, 'name' => 'PT Uji Coba', 'is_active' => true]));
        $tenant->domains()->create(['domain' => self::TENANT_ID]);

        copy($this->tenantTemplatePath(), database_path($tenant->database()->getName()));

        tenancy()->initialize($tenant);
        $this->tenant = $tenant;

        $this->useHost(self::TENANT_HOST);
    }

    /**
     * Tenant tambahan (database disalin dari template) untuk menguji isolasi data antarperusahaan.
     */
    protected function createTenantFromTemplate(string $id, array $attributes = []): Tenant
    {
        $tenant = Tenant::withoutEvents(fn (): Tenant => Tenant::create([
            'id' => $id,
            'name' => 'PT '.ucfirst($id),
            'is_active' => true,
            ...$attributes,
        ]));
        $tenant->domains()->create(['domain' => $id]);

        copy($this->tenantTemplatePath(), database_path($tenant->database()->getName()));

        return $tenant;
    }

    /**
     * Pindah ke konteks domain pusat (panel pemilik SaaS).
     */
    protected function useCentralContext(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->useHost('localhost');
    }

    protected function useHost(string $host): void
    {
        config(['app.url' => "http://{$host}"]);
        URL::forceRootUrl("http://{$host}");
    }

    private function tenantTemplatePath(): string
    {
        if (self::$tenantTemplatePath !== null && file_exists(self::$tenantTemplatePath)) {
            return self::$tenantTemplatePath;
        }

        $path = database_path(config('tenancy.database.prefix').'_template.sqlite');
        file_put_contents($path, '');

        config(['database.connections.tenant_template' => [
            ...config('database.connections.sqlite'),
            'database' => $path,
        ]]);

        Artisan::call('migrate', [
            '--database' => 'tenant_template',
            '--path' => database_path('migrations/tenant'),
            '--realpath' => true,
            '--force' => true,
        ]);

        app('db')->purge('tenant_template');

        return self::$tenantTemplatePath = $path;
    }
}
