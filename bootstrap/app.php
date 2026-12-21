<?php

use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Honour X-Forwarded-* headers only from proxies listed in TRUSTED_PROXIES
        // (comma-separated IPs/CIDRs). Never trust arbitrary clients by default.
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))
        )));
        $middleware->trustProxies(at: $trustedProxies);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'permission' => EnsureUserHasPermission::class,
            'activity' => \App\Http\Middleware\LogActivity::class,
            'api.key' => \App\Http\Middleware\AuthenticateApiKey::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Pesan bawaan Laravel untuk token CSRF tidak menjelaskan apa yang harus
        // dilakukan pengguna, jadi diganti dengan pesan yang bisa ditindaklanjuti.
        $exceptions->render(fn (TokenMismatchException $exception, Request $request) => $request->expectsJson()
            ? response()->json([
                'message' => 'Sesi Anda sudah kedaluwarsa. Muat ulang halaman ini, lalu coba lagi.',
            ], 419)
            : null);
    })->create();
