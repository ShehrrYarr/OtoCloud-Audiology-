<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

/**
 * Lab admins manage every patient of their own lab; customers may only view
 * the single patient record linked to their account. The super admin manages
 * labs, not clinical records.
 */
class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isLabAdmin();
    }

    public function view(User $user, Patient $patient): bool
    {
        if ($user->isLabAdmin()) {
            return $user->lab_id === $patient->lab_id;
        }

        return $user->isCustomer() && $patient->user_id === $user->id && $patient->lab_id === $user->lab_id;
    }

    public function create(User $user): bool
    {
        return $user->isLabAdmin();
    }

    public function update(User $user, Patient $patient): bool
    {
        return $user->isLabAdmin() && $user->lab_id === $patient->lab_id;
    }

    public function delete(User $user, Patient $patient): bool
    {
        return $this->update($user, $patient);
    }

    public function manageCredentials(User $user, Patient $patient): bool
    {
        return $this->update($user, $patient);
    }
}
