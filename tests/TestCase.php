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

    /**
     * Switching users like a real sign-in does: Auth::login() stores the new user's password
     * hash for AuthenticateSession, while actingAs() alone would keep the previous user's.
     */
    public function be(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        if ($this->app->bound('session.store')) {
            $this->app['session.store']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));
        }

        // Like ShopUrlDefaults: route() in tests fills in the signed-in user's shop.
        if ($user instanceof User && $user->lab_id && ($slug = Lab::whereKey($user->lab_id)->value('slug'))) {
            \Illuminate\Support\Facades\URL::defaults(['lab' => $slug]);
        }

        return parent::be($user, $guard);
    }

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

    /** As if the request were on /{slug}: the shop that pages and route() calls use. */
    protected function onShop(Lab $lab): void
    {
        app()->instance('shop', $lab);
        \Illuminate\Support\Facades\URL::defaults(['lab' => $lab->slug]);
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
