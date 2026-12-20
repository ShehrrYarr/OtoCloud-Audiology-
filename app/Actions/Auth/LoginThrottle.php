<?php

namespace App\Actions\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** 5 failed attempts per identifier + IP, then a lockout. */
class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private string $scope, private string $identifier, private string $field) {}

    public function key(): string
    {
        return 'login:'.$this->scope.':'.Str::transliterate(Str::lower($this->identifier)).'|'.Request::ip();
    }

    public function ensureNotLocked(): void
    {
        if (! RateLimiter::tooManyAttempts($this->key(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->key());

        throw ValidationException::withMessages([
            $this->field => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
        ]);
    }

    public function hit(): void
    {
        RateLimiter::hit($this->key());
    }

    public function clear(): void
    {
        RateLimiter::clear($this->key());
    }
}
