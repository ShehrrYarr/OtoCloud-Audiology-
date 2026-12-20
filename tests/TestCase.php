<?php

namespace Tests;

use App\Actions\Labs\ProvisionLab;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\User;
use App\Services\PortalAccountManager;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    public const PASSWORD = 'Secret#123';

    /** A lab provisioned the real way: lab + its single lab admin. */
    protected function createLab(array $attributes = []): Lab
    {
        $code = $attributes['code'] ?? Str::upper(Str::random(3));

        return app(ProvisionLab::class)->handle([
            'name' => $attributes['name'] ?? "Lab {$code}",
            'code' => $code,
            'city' => 'Bahawalpur',
            'is_active' => $attributes['is_active'] ?? true,
        ], [
            'name' => "Admin {$code}",
            'email' => $attributes['admin_email'] ?? Str::lower($code).'.admin@example.test',
            'password' => self::PASSWORD,
        ])->fresh();
    }

    protected function adminOf(Lab $lab): User
    {
        return $lab->admin()->firstOrFail();
    }

    protected function createPatient(Lab $lab, array $attributes = []): Patient
    {
        return app(TenantContext::class)->run($lab->id, fn () => Patient::factory()->create([
            'lab_id' => $lab->id,
            ...$attributes,
        ]));
    }

    /** Patient + customer portal login sharing the patient's identifiers. */
    protected function createCustomer(Lab $lab, array $attributes = []): User
    {
        $patient = $this->createPatient($lab, $attributes);

        return app(TenantContext::class)->run($lab->id,
            fn () => app(PortalAccountManager::class)->setCredentials($patient, self::PASSWORD));
    }
}
