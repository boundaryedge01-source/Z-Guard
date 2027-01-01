<?php

use App\Http\Middleware\EnsureActiveEmployee;
use App\Http\Middleware\EnsureAppMfaIsSetUp;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureTenantIsAccessible;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'employee' => EnsureActiveEmployee::class,
            'tenant.accessible' => EnsureTenantIsAccessible::class,
            'module' => EnsureModuleEnabled::class,
            'app.mfa' => EnsureAppMfaIsSetUp::class,
        ]);

        // API tidak punya halaman login: tamu mendapat 401 JSON, web diarahkan ke login panel admin.
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : '/admin/login');

        // Penanda route yang boleh diakses dari domain pusat maupun domain tenant (stancl UniversalRoutes).
        $middleware->group('universal', []);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Domain yang tidak terdaftar sebagai perusahaan penyewa diperlakukan sebagai halaman tidak ada.
        $exceptions->map(TenantCouldNotBeIdentifiedException::class, fn (TenantCouldNotBeIdentifiedException $exception) => new NotFoundHttpException('Perusahaan tidak ditemukan.', $exception));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
