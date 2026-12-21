<?php

namespace App\Actions\Auth;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Email + password login: lab admins on their shop's page, super admins at /superadmin/login. */
class AuthenticateStaff
{
    public function __construct(private CompleteLogin $completeLogin) {}

    public function handle(string $email, string $password, Role $role, bool $remember = false, ?Lab $lab = null): User
    {
        $email = mb_strtolower(trim($email));
        $throttle = new LoginThrottle($role->value.($lab ? ':'.$lab->id : ''), $email, 'email');
        $throttle->ensureNotLocked();

        $user = User::query()
            ->where('email', $email)
            ->where('role', $role->value)
            ->when($role === Role::LabAdmin, fn ($q) => $q->where('lab_id', $lab?->id ?? 0))
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            $throttle->hit();

            throw ValidationException::withMessages(['email' => trans('auth.failed')]);
        }

        if ($role === Role::LabAdmin && ($problem = $user->lab?->accessProblem() ?? ($user->lab ? null : 'This lab no longer exists.'))) {
            throw ValidationException::withMessages(['email' => $problem]);
        }

        $throttle->clear();
        $this->completeLogin->handle($user, $remember);

        return $user;
    }
}
