<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

/** Lab admins manage their own lab's referring doctors; nobody else does. */
class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isLabAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isLabAdmin();
    }

    public function update(User $user, Doctor $doctor): bool
    {
        return $user->isLabAdmin() && $user->lab_id === $doctor->lab_id;
    }

    public function delete(User $user, Doctor $doctor): bool
    {
        return $this->update($user, $doctor);
    }
}
