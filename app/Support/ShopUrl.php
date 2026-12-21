<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\User;

/**
 * Every shop (lab) lives under its own slug: /{slug} is its sign-in page and
 * /{slug}/... its workspace and patient portal. Super admins live at /superadmin.
 */
class ShopUrl
{
    /** Where a user lands after signing in. */
    public static function home(User $user): string
    {
        return match ($user->role) {
            Role::SuperAdmin => route('ops.dashboard'),
            default => $user->lab ? route($user->role->homeRoute(), ['lab' => $user->lab->slug]) : route('home'),
        };
    }

    /** The sign-in page for this user (their shop's page; /superadmin/login for super admins). */
    public static function login(?User $user): string
    {
        return match (true) {
            $user === null => route('home'),
            $user->role === Role::SuperAdmin => route('ops.login'),
            $user->lab !== null => self::shopLogin($user->lab, $user->role === Role::LabAdmin ? 'admin' : null),
            default => route('home'),
        };
    }

    /** A shop's sign-in page; $tab = 'admin' opens the Lab admin tab. */
    public static function shopLogin(Lab $lab, ?string $tab = null): string
    {
        return route('shop.login', array_filter(['lab' => $lab->slug, 'as' => $tab]));
    }
}
