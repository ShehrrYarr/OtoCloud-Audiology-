<?php

use App\Enums\Conduction;
use App\Diagnostics\Catalog;
use App\Enums\Ear;
use App\Models\Appointment;
use App\Models\AudiologySession;
use App\Models\DiagnosticModuleData;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\TympanometryRecord;
use App\Models\User;
use App\Reports\ReportContext;
use App\Reports\WrittenReport;
use App\Services\PersonIdGenerator;
use App\Support\Demo\DemoLab;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

it('seeds Aswad Fatima with the audiogram and tympanogram from the clinic screenshots', function () {
    $this->seed();

    $lab = Lab::where('code', 'HLC')->firstOrFail();
    $aswad = Patient::withoutGlobalScopes()->where('lab_id', $lab->id)->where('person_id', '04121701')->firstOrFail();
    $session = $aswad->audiologySessions()->withoutGlobalScopes()->sole();
    $points = $session->audiogramPoints()->withoutGlobalScopes()->get();

    $thresholds = fn (Ear $ear, Conduction $conduction) => $points
        ->filter(fn ($p) => $p->ear === $ear && $p->conduction === $conduction)
        ->sortBy('frequency_hz')->pluck('db_hl', 'frequency_hz')->all();

    expect($aswad->full_name)->toBe('Aswad Fatima')
        ->and($aswad->birth_date->format('Y-m-d'))->toBe('2015-11-02')
        ->and($session->session_datetime->format('Y-m-d H:i:s'))->toBe('2017-12-04 14:50:24')
        ->and($thresholds(Ear::Right, Conduction::Air))->toBe([250 => 35, 500 => 40, 1000 => 30, 2000 => 30, 4000 => 35, 8000 => 40])
        ->and($thresholds(Ear::Left, Conduction::Air))->toBe([250 => 30, 500 => 30, 1000 => 40, 2000 => 35, 4000 => 30, 8000 => 30])
        ->and($thresholds(Ear::Right, Conduction::Bone))->toBe([250 => 10, 500 => 10, 1000 => 15, 2000 => 15, 4000 => 10]);

    $tymps = TympanometryRecord::withoutGlobalScopes()->where('audiology_session_id', $session->id)->get()->keyBy('ear');

    expect([(string) $tymps['right']->volume_ml, $tymps['right']->pressure_dapa, (string) $tymps['right']->compliance_ml, $tymps['right']->gradient_dapa])
        ->toBe(['0.70', -28, '0.33', 96])
        ->and([(string) $tymps['left']->volume_ml, $tymps['left']->pressure_dapa, (string) $tymps['left']->compliance_ml, $tymps['left']->gradient_dapa])
        ->toBe(['0.57', -160, '0.35', 156]);
});

it('rebuilds the shared demo lab with demo:reset', function () {
    $this->seed();
    $before = Lab::where('is_demo', true)->sole();

    $this->artisan('demo:reset')->assertSuccessful();

    $after = Lab::where('is_demo', true)->sole();
    expect($after->id)->not->toBe($before->id)
        ->and(Patient::withoutGlobalScopes()->where('lab_id', $after->id)->count())->toBe(30)
        ->and(Lab::count())->toBe(3);
});

it('gives the demo lab a recent caseload that its own forms would accept', function () {
    $lab = app(DemoLab::class)->rebuild();

    app(TenantContext::class)->run($lab->id, function () {
        $sessions = AudiologySession::with('audiogramPoints', 'tympanometryRecords', 'patient')->get();
        expect($sessions->count())->toBeGreaterThan(45)
            ->and($sessions->where('session_datetime', '>=', now()->subYear())->count())->toBeGreaterThan(30)
            ->and($sessions->every(fn ($s) => $s->session_datetime->gte($s->patient->birth_date)))->toBeTrue();

        foreach (DiagnosticModuleData::all() as $module) {
            expect(Validator::make($module->payload_json, Catalog::rules($module->module_key))->errors()->all())->toBe([], $module->module_key)
                ->and(Catalog::hasResults($module->module_key, $module->payload_json))->toBeTrue($module->module_key);
        }

        // Every kind of result has an example.
        $written = $sessions->flatMap(fn ($s) => array_values((new WrittenReport(ReportContext::forSession($s)))->lines()));
        $texts = $written->pluck('text')->unique()->implode("\n");
        foreach (['within normal range.', 'conductive hearing loss.', 'sensorineural hearing loss.', 'mixed hearing loss.', 'Bone conduction not tested.', 'Profound', 'Severe',
            'Suggesting OME', 'Suggesting T.M Perforation', 'Reduced ECV Suggesting Wax', 'Low Compliance with Reduced', 'High Compliance', 'Refer', 'Pass'] as $example) {
            expect($texts)->toContain($example);
        }
        expect($written->pluck('review')->filter()->count())->toBeGreaterThan(0)
            ->and(Patient::latest()->first()->full_name)->toBe('Usman Ghani')
            ->and(Appointment::whereDate('scheduled_at', \App\Support\ClinicClock::now()->toDateString())->count())->toBe(Patient::where('with_schedule_today', true)->count());
    });
});

it('signs visitors into the demo lab with one click', function (string $role, string $home) {
    $this->seed();

    $this->post(route('demo.login', $role))->assertRedirect(route($home, ['lab' => \App\Models\Lab::where('is_demo', true)->value('slug')]));

    expect(auth()->user()->is_demo)->toBeTrue()
        ->and(auth()->user()->lab->is_demo)->toBeTrue();
})->with([
    'lab admin' => ['lab-admin', 'lab.dashboard'],
    'customer' => ['customer', 'portal.dashboard'],
]);

it('generates Person IDs as DDMMYY plus a daily counter per lab', function () {
    $labA = $this->createLab(['code' => 'AAA']);
    $labB = $this->createLab(['code' => 'BBB']);
    $generator = app(PersonIdGenerator::class);
    $day = Carbon::parse('2026-12-20');

    expect($generator->next($labA, $day))->toBe('20122601');

    $this->createPatient($labA, ['person_id' => '20122601']);
    $this->createPatient($labA, ['person_id' => '20122602']);

    expect($generator->next($labA, $day))->toBe('20122603')
        ->and($generator->next($labB, $day))->toBe('20122601')
        ->and($generator->next($labA, $day->copy()->addDay()))->toBe('21122601');
});

it('seeds only plans, the super admin and the demo lab when sample labs are off', function () {
    config(['otocloud.seed.sample_labs' => false]);

    $this->seed();

    expect(App\Models\Lab::pluck('is_demo')->all())->toBe([true])
        ->and(App\Models\Plan::count())->toBe(3)
        ->and(User::where('email', config('otocloud.seed.super_admin_email'))->value('role'))->toBe(App\Enums\Role::SuperAdmin);
});
