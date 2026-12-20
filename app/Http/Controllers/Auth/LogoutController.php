<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    public function __invoke(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $loginRoute = $user?->role->loginRoute() ?? 'login';

        if ($user) {
            $audit->log('auth.logout', $user, "{$user->role->label()} signed out");
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($user?->is_demo ? 'home' : $loginRoute);
    }
}
