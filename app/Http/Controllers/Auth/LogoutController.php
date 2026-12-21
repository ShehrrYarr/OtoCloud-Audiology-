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
        $loginUrl = \App\Support\ShopUrl::login($user);

        if ($user) {
            $audit->log('auth.logout', $user, "{$user->role->label()} signed out");
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $user?->is_demo ? redirect()->route('home') : redirect()->to($loginUrl);
    }
}
