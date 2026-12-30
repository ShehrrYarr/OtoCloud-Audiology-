<?php

use App\Http\Middleware\EnsureLabIsActive;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Written by the browser (layout switch), read by the server: not encrypted.
        $middleware->encryptCookies(except: [\App\Support\LabLayout::COOKIE]);
        $middleware->prepend(\App\Http\Middleware\AssignRequestId::class);
        $middleware->web(prepend: [\App\Http\Middleware\LaptopOnly::class]);
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class, \App\Http\Middleware\ShopUrlDefaults::class]);
        // A password change or reset signs that account out everywhere else.
        $middleware->authenticateSessions();
        $middleware->alias([
            'role' => EnsureRole::class,
            'lab.active' => EnsureLabIsActive::class,
            'shop' => \App\Http\Middleware\ResolveShop::class,
        ]);
        // Find the shop before sign-in checks: unknown addresses are a 404, and guests go to that shop's page.
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\ResolveShop::class);

        // Guests go to the sign-in page of the shop whose page they asked for.
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('superadmin', 'superadmin/*')) {
                return route('ops.login');
            }
            $shop = \App\Http\Middleware\ResolveShop::current()
                ?? \App\Models\Lab::where('slug', (string) $request->segment(1))->first();

            return $shop ? \App\Support\ShopUrl::shopLogin($shop, $request->is('*/portal', '*/portal/*') ? null : 'admin') : route('home');
        });

        $middleware->redirectUsersTo(fn (Request $request) => \App\Support\ShopUrl::home($request->user()));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontReport(\App\Offline\OfflineTooLong::class);
    })->create();
