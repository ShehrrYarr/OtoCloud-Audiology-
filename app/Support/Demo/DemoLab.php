<?php

namespace App\Support\Demo;

use App\Actions\Labs\ProvisionLab;
use App\Models\Lab;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;

/**
 * The shared, publicly reachable demo lab ("Try the demo" on the landing page).
 * Rebuilt from scratch by `php artisan demo:reset` (scheduled nightly).
 */
class DemoLab
{
    public function __construct(
        private ProvisionLab $provision,
        private SampleClinicData $sample,
        private DemoCaseload $caseload,
    ) {}

    public function rebuild(): Lab
    {
        return DB::transaction(function () {
            // Cascading FKs remove the lab's users, patients, sessions and points.
            Lab::where('is_demo', true)->get()->each->delete();

            $password = config('otocloud.seed.password');

            $lab = $this->provision->handle([
                'name' => 'OtoCloud Demo Clinic',
                'code' => config('otocloud.demo.lab_code'),
                'phone' => '0622-000000',
                'email' => 'demo@otocloud.test',
                'address' => '1 Model Town',
                'city' => 'Bahawalpur',
                'plan_id' => Plan::where('slug', 'professional')->value('id'),
                'is_active' => true,
            ], [
                'name' => 'Demo Audiologist',
                'email' => config('otocloud.demo.admin_email'),
                'password' => $password,
            ], demo: true);

            $this->sample->populate($lab->fresh(), $password, demo: true);
            $this->caseload->populate($lab->fresh());

            return $lab;
        });
    }
}
