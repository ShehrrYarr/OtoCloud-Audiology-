<?php

namespace Database\Seeders;

use App\Actions\Labs\ProvisionLab;
use App\Enums\Role;
use App\Models\Plan;
use App\Models\User;
use App\Support\Demo\DemoLab;
use App\Support\Demo\SampleClinicData;
use Illuminate\Database\Seeder;

/**
 * Seeded logins (development values live in config/otocloud.php / .env):
 *  - Super admin:  SEED_SUPER_ADMIN_EMAIL / SEED_SUPER_ADMIN_PASSWORD at /superadmin/login
 *  - Lab admins:   admin@hlc.test, admin@lhc.test, demo.admin@otocloud.test (SEED_DEFAULT_PASSWORD)
 *  - Customers:    email, mobile or CNIC of patients with a portal login (SEED_DEFAULT_PASSWORD)
 *                  Muhammad Ali (CNIC 31202-3456703-5) exists at two labs → lab chooser.
 */
class DatabaseSeeder extends Seeder
{
    public function run(ProvisionLab $provision, SampleClinicData $sample, DemoLab $demo): void
    {
        $password = config('otocloud.seed.password');

        $plans = collect([
            ['name' => 'Starter', 'slug' => 'starter', 'description' => 'Single-audiologist clinics.', 'max_patients' => 500, 'max_storage_mb' => 1024],
            ['name' => 'Professional', 'slug' => 'professional', 'description' => 'Busy clinics with full diagnostics.', 'max_patients' => 5000, 'max_storage_mb' => 10240],
            ['name' => 'Enterprise', 'slug' => 'enterprise', 'description' => 'Hospital departments and chains.', 'max_patients' => null, 'max_storage_mb' => null],
        ])->mapWithKeys(fn (array $plan) => [$plan['slug'] => Plan::create($plan)]);

        User::create([
            'name' => 'OtoCloud Operations',
            'email' => config('otocloud.seed.super_admin_email'),
            'password' => config('otocloud.seed.super_admin_password'),
            'role' => Role::SuperAdmin,
            'email_verified_at' => now(),
        ]);

        if (! config('otocloud.seed.sample_labs')) {
            $demo->rebuild();

            return;
        }

        $bahawalpur = $provision->handle([
            'name' => 'Audiology Center Bahawalpur',
            'code' => 'HLC',
            'phone' => '062-2881234',
            'email' => 'info@audiologybwp.pk',
            'address' => 'Circular Road, near Farid Gate',
            'city' => 'Bahawalpur',
            'plan_id' => $plans['professional']->id,
            'subscription_ends_at' => now()->addYear(),
        ], [
            'name' => 'Safdar Ali',
            'email' => 'admin@hlc.test',
            'password' => $password,
        ]);
        $sample->populate($bahawalpur->fresh(), $password);

        $lahore = $provision->handle([
            'name' => 'Lahore Hearing Care',
            'code' => 'LHC',
            'phone' => '042-35761234',
            'email' => 'contact@lahorehearing.pk',
            'address' => '45-B Gulberg III',
            'city' => 'Lahore',
            'plan_id' => $plans['starter']->id,
            'subscription_ends_at' => now()->addMonths(6),
        ], [
            'name' => 'Ayesha Khan',
            'email' => 'admin@lhc.test',
            'password' => $password,
        ]);
        $sample->populate($lahore->fresh(), $password, onlyPersonIds: ['16021801', '19021801']);

        $demo->rebuild();
    }
}
