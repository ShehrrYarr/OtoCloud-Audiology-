<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** Outside /{lab} routes (files, Livewire updates), links default to the signed-in user's own shop. */
class ShopUrlDefaults
{
    public function handle(Request $request, Closure $next): Response
    {
        // Just the slug: leave the user's lab relation unloaded for the checks that follow.
        $labId = $request->user()?->lab_id;
        if ($labId && ($slug = \App\Models\Lab::whereKey($labId)->value('slug'))) {
            URL::defaults(['lab' => $slug]);
        }

        return $next($request);
    }
}
