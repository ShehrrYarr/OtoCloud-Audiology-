<?php

namespace App\Exceptions;

use App\Enums\Role;
use App\Models\User;
use DomainException;

/** Each lab may have exactly one lab_admin account. */
class SingleLabAdminViolation extends DomainException
{
    public static function assertSlotFree(?int $labId, ?int $ignoreUserId = null): void
    {
        if ($labId === null) {
            return;
        }

        $taken = User::query()
            ->where('lab_id', $labId)
            ->where('role', Role::LabAdmin->value)
            ->when($ignoreUserId, fn ($q) => $q->whereKeyNot($ignoreUserId))
            ->exists();

        if ($taken) {
            throw new self('This lab already has a lab admin account. Each lab can have only one.');
        }
    }
}
