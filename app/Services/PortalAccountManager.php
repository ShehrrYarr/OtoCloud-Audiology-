<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates the customer-portal login attached to a patient.
 * One account per patient; identifiers are the patient's email / mobile / CNIC.
 */
class PortalAccountManager
{
    public function __construct(private AuditLogger $audit) {}

    public function setCredentials(Patient $patient, string $password): User
    {
        if (! $patient->email && ! $patient->mobile && ! $patient->cnic) {
            throw ValidationException::withMessages([
                'password' => 'Add an email, mobile number or CNIC to the patient before creating a portal login.',
            ]);
        }

        return DB::transaction(function () use ($patient, $password) {
            $user = $patient->user ?? new User([
                'lab_id' => $patient->lab_id,
                'role' => Role::Customer,
            ]);

            $user->fill([
                'name' => $patient->full_name,
                'email' => $patient->email,
                'phone' => $patient->mobile,
                'cnic' => $patient->cnic,
                'password' => $password,
                'is_demo' => $user->is_demo ?? false,
            ]);

            $this->assertIdentifiersFree($user, $patient);

            $created = ! $user->exists;
            $user->save();

            if ($patient->user_id !== $user->id) {
                $patient->user()->associate($user)->save();
            }

            $this->audit->log($created ? 'portal.account_created' : 'portal.password_reset', $patient,
                ($created ? 'Portal login created for ' : 'Portal password reset for ').$patient->full_name);

            return $user;
        });
    }

    /** Keeps an existing portal login's identifiers in step with the patient record. */
    public function syncIdentifiers(Patient $patient): void
    {
        if (! $patient->user) {
            return;
        }

        $patient->user->fill([
            'name' => $patient->full_name,
            'email' => $patient->email,
            'phone' => $patient->mobile,
            'cnic' => $patient->cnic,
        ]);

        $this->assertIdentifiersFree($patient->user, $patient);
        $patient->user->save();
    }

    public function revoke(Patient $patient): void
    {
        if ($user = $patient->user) {
            $patient->user()->dissociate()->save();
            $user->delete();
            $this->audit->log('portal.account_revoked', $patient, 'Portal login removed for '.$patient->full_name);
        }
    }

    private function assertIdentifiersFree(User $user, Patient $patient): void
    {
        $fields = ['email' => 'email', 'phone' => 'mobile', 'cnic' => 'cnic'];
        $errors = [];

        foreach ($fields as $column => $patientField) {
            $value = $column === 'email' ? $user->email : $user->{$column};

            if (! $value) {
                continue;
            }

            $clash = User::query()
                ->where('lab_id', $patient->lab_id)
                ->where($column, $column === 'email' ? mb_strtolower($value) : $value)
                ->when($user->exists, fn ($q) => $q->whereKeyNot($user->id))
                ->exists();

            if ($clash) {
                $errors[$patientField] = "Another portal account in this lab already uses this {$patientField}.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
