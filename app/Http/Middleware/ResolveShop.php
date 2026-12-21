<?php

namespace App\Http\Middleware;

use App\Models\Lab;
use App\Support\ShopUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes under /{lab}: finds the shop by its slug, makes every route() call inside it
 * fill in that slug, and keeps people signed in to one shop out of another shop's pages.
 * Also runs on Livewire updates (persistent middleware), so actions keep the shop context.
 */
class ResolveShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $slug = $route?->parameter('lab');
        $lab = $slug instanceof Lab ? $slug : (is_string($slug) ? Lab::where('slug', $slug)->first() : null);

        abort_if($lab === null, 404);

        URL::defaults(['lab' => $lab->slug]);
        $route->forgetParameter('lab'); // pages and controllers don't take it as an argument
        app()->instance('shop', $lab);
        View::share('shop', $lab);

        $user = $request->user();
        if ($user && $user->lab_id !== null && $user->lab_id !== $lab->id && ! $route->named('shop.*', 'password.request')) {
            return redirect()->to(ShopUrl::shopLogin($lab))
                ->with('status', 'You were signed in to another lab. Sign in here to switch.');
        }

        return $next($request);
    }

    /** The shop of the current request, if it is under /{lab}. */
    public static function current(): ?Lab
    {
        return app()->bound('shop') ? app('shop') : null;
    }
}
