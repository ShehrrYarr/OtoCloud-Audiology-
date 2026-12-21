<?php

namespace App\Actions\Auth;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\User;
use App\Support\Identifiers;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Patient sign-in on a shop's page, by email, mobile number or CNIC.
 * Accounts are per lab, and the page already says which lab, so exactly one account can match.
 */
class AuthenticateCustomer
{
    public function handle(string $identifier, string $password, Lab $lab): User
    {
        $throttle = new LoginThrottle('customer:'.$lab->id, Identifiers::digits($identifier) ?: $identifier, 'identifier');
        $throttle->ensureNotLocked();

        $detected = Identifiers::detect($identifier);

        if ($detected === null) {
            throw ValidationException::withMessages([
                'identifier' => 'Enter a valid email, mobile number (03XX-XXXXXXX) or CNIC (XXXXX-XXXXXXX-X).',
            ]);
        }

        $user = User::query()
            ->where('lab_id', $lab->id)
            ->where('role', Role::Customer->value)
            ->where($detected['type'], $detected['value'])
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            $throttle->hit();

            throw ValidationException::withMessages(['identifier' => trans('auth.failed')]);
        }

        if (! $lab->hasAccess()) {
            throw ValidationException::withMessages([
                'identifier' => 'This lab\'s portal is currently unavailable. Please contact the lab.',
            ]);
        }

        $throttle->clear();

        return $user;
    }
}
