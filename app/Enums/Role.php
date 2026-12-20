<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case LabAdmin = 'lab_admin';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::LabAdmin => 'Lab Admin',
            self::Customer => 'Customer',
        };
    }

    /** Route name of the landing screen after login. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::SuperAdmin => 'ops.dashboard',
            self::LabAdmin => 'lab.dashboard',
            self::Customer => 'portal.dashboard',
        };
    }

    /** Route name of the login screen for this role. */
    public function loginRoute(): string
    {
        return match ($this) {
            self::SuperAdmin => 'ops.login',
            self::LabAdmin => 'login',
            self::Customer => 'portal.login',
        };
    }
}
