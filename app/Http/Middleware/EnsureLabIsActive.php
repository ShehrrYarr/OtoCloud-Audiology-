<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs lab users out as soon as their lab is suspended, its subscription ends, or it is deleted. */
class EnsureLabIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->lab_id !== null && ($problem = $user->lab?->accessProblem() ?? ($user->lab ? null : 'Your lab no longer exists.'))) {
            $loginUrl = \App\Support\ShopUrl::login($user);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->to($loginUrl)
                ->with('status', $problem);
        }

        return $next($request);
    }
}
