<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\CompleteLogin;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/** One-click sign-in to the shared demo lab from the landing page. */
class DemoLoginController extends Controller
{
    public function __invoke(string $role, CompleteLogin $completeLogin): RedirectResponse
    {
        $role = match ($role) {
            'lab-admin' => Role::LabAdmin,
            'customer' => Role::Customer,
            default => abort(404),
        };

        $user = User::query()
            ->where('role', $role->value)
            ->where('is_demo', true)
            ->whereHas('lab', fn ($q) => $q->where('is_demo', true)->where('is_active', true))
            ->when($role === Role::Customer, fn ($q) => $q->has('patient'))
            ->orderBy('id')
            ->first();

        if (! $user) {
            return redirect()->route('home')->with('status', 'The demo is being reset. Please try again in a minute.');
        }

        if (Auth::check()) {
            Auth::guard('web')->logout();
        }

        $completeLogin->handle($user);

        return redirect()->to(\App\Support\ShopUrl::home($user));
    }
}
