<?php

namespace App\Actions\Auth;

use App\Enums\Role;
use App\Models\User;
use App\Support\Identifiers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Customer portal login by email, mobile number or CNIC.
 *
 * Accounts are per lab, so one identifier can match accounts at several labs.
 * Returns every active-lab account whose password matches; the caller logs in
 * directly when there is one, or asks the customer to pick a lab otherwise.
 */
class AuthenticateCustomer
{
    public const PENDING_SESSION_KEY = 'portal.pending_accounts';

    /**
     * @return Collection<int, User>
     */
    public function handle(string $identifier, string $password): Collection
    {
        $throttle = new LoginThrottle('customer', Identifiers::digits($identifier) ?: $identifier, 'identifier');
        $throttle->ensureNotLocked();

        $detected = Identifiers::detect($identifier);

        if ($detected === null) {
            throw ValidationException::withMessages([
                'identifier' => 'Enter a valid email, mobile number (03XX-XXXXXXX) or CNIC (XXXXX-XXXXXXX-X).',
            ]);
        }

        $matches = User::query()
            ->with('lab')
            ->where('role', Role::Customer->value)
            ->where($detected['type'], $detected['value'])
            ->get()
            ->filter(fn (User $user) => Hash::check($password, $user->password))
            ->values();

        if ($matches->isEmpty()) {
            $throttle->hit();

            throw ValidationException::withMessages(['identifier' => trans('auth.failed')]);
        }

        $active = $matches->filter(fn (User $user) => $user->lab?->hasAccess())->values();

        if ($active->isEmpty()) {
            throw ValidationException::withMessages([
                'identifier' => 'Your lab\'s portal is currently unavailable. Please contact the lab.',
            ]);
        }

        $throttle->clear();

        return $active;
    }
}
