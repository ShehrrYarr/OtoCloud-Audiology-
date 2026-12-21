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
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Written by the browser (layout switch), read by the server: not encrypted.
        $middleware->encryptCookies(except: [\App\Support\LabLayout::COOKIE]);
        $middleware->prepend(\App\Http\Middleware\AssignRequestId::class);
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);
        // A password change or reset signs that account out everywhere else.
        $middleware->authenticateSessions();
        $middleware->alias([
            'role' => EnsureRole::class,
            'lab.active' => EnsureLabIsActive::class,
        ]);

        // Each audience has its own sign-in screen.
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('ops', 'ops/*') => route('ops.login'),
            $request->is('portal', 'portal/*') => route('portal.login'),
            default => route('login'),
        });

        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->homeRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
