<?php

namespace App\Http\Middleware;

use App\Offline\Laptop;
use App\Offline\LeaveClinic;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the laptop program and the website apart. The laptop has a setup page and a PIN page
 * instead of the public site, the sign-in pages and the platform's own pages; the website
 * does not have those two.
 */
class LaptopOnly
{
    private const LAPTOP_PAGES = ['setup', 'pin', 'offline/status'];

    private const WEBSITE_PAGES = ['/', 'login', 'portal/login', 'reset-password/*', 'demo/*', 'superadmin', 'superadmin/*', 'impersonation/*', '*/forgot-password', '*/portal', '*/portal/*'];

    private const HOSTS = ['localhost', '127.0.0.1'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Laptop::is()) {
            abort_if($request->is(...self::LAPTOP_PAGES), 404);

            return $next($request);
        }

        // Another website could otherwise point its own name at this computer and read the pages.
        $host = $request->getHost();
        abort_unless(in_array($host, self::HOSTS, true) || str_ends_with($host, '.localhost'), 403);

        if ($request->is('livewire/*', 'up')) {
            return $next($request);
        }
        $ready = Laptop::isReady();
        if (! $ready && ! $request->is('setup')) {
            return redirect()->route('laptop.setup');
        }
        $lab = $ready ? Laptop::lab() : null;
        if ($ready && ($request->is('setup', ...self::WEBSITE_PAGES) || $request->path() === $lab?->slug)) {
            return redirect()->route('laptop.pin');
        }
        // The clinic is being taken off this laptop: nothing new is started.
        if ($ready && ! $request->is('pin') && LeaveClinic::isUnderWay()) {
            return redirect()->route('laptop.pin');
        }

        return $next($request);
    }
}
