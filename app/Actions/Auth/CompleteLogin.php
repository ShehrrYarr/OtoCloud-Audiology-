<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class CompleteLogin
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $user, bool $remember = false): void
    {
        Auth::login($user, $remember);
        session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $this->audit->log('auth.login', $user, "{$user->role->label()} signed in", actor: $user);
    }
}
