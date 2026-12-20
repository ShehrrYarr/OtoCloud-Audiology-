<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs lab users out as soon as their lab is suspended or deleted. */
class EnsureLabIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->lab_id !== null && ! $user->lab?->is_active) {
            $loginRoute = $user->role->loginRoute();

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route($loginRoute)
                ->with('status', 'Your lab account is suspended. Please contact the OtoCloud team.');
        }

        return $next($request);
    }
}
