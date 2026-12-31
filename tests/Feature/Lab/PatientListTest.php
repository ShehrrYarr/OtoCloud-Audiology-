<?php

use App\Models\AudiologySession;
use App\Models\AuditLog;
use App\Models\DeviceTest;
use App\Models\Doctor;
use App\Models\Patient;
use App\Support\PatientVisits;
use App\Support\Xlsx;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->travelTo('2026-12-20 10:00:00');
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));

    $this->doctor = Doctor::create(['lab_id' => $this->lab->id, 'name' => 'Dr. Test Referrer']);
    $patient = fn (string $first, ?Doctor $doctor = null) => Patient::factory()->create(['lab_id' => $this->lab->id, 'first_name' => $first, 'last_name' => 'Sample', 'referring_doctor_id' => $doctor?->id]);
    $visit = fn (Patient $patient, string $at) => AudiologySession::create(['lab_id' => $this->lab->id, 'patient_id' => $patient->id, 'session_datetime' => $at]);

    // Amber: twice in December (PTA, then tympanometry) and once in October.
    $this->amber = $patient('Amber', $this->doctor);
    $visit($this->amber, '2026-10-05 09:00:00');
    $pta = $visit($this->amber, '2026-12-01 00:00:00');
    $pta->audiogramPoints()->create(['lab_id' => $this->lab->id, 'ear' => 'right', 'conduction' => 'air', 'masked' => false, 'curve_type' => 'HL', 'frequency_hz' => 1000, 'db_hl' => 30]);
    $visit($this->amber, '2026-12-15 11:00:00')->tympanometryRecords()->create(['lab_id' => $this->lab->id, 'patient_id' => $this->amber->id, 'ear' => 'right', 'probe_hz' => 226, 'compliance_ml' => 0.6, 'recorded_at' => '2026-12-15 11:00:00']);

    // Bilal: new on the last evening of December's list, an ABR from the Sentiero, no doctor.
    $this->bilal = $patient('Bilal');
    $abr = $visit($this->bilal, '2026-12-31 23:30:00');
    DeviceTest::create(['lab_id' => $this->lab->id, 'device_test_id' => (string) Str::uuid(), 'type' => 'quick_abr', 'ear' => 'right', 'tested_at' => $abr->session_datetime, 'payload_json' => [], 'patient_id' => $this->bilal->id, 'audiology_session_id' => $abr->id]);
});

it('counts each patient once a month and says how many were new', function () {
    $months = collect(PatientVisits::months())->keyBy('label');

    expect($months)->toHaveCount(12)
        ->and($months->keys()->first())->toBe('Dec 2026')
        ->and($months['Dec 2026'])->toMatchArray(['seen' => 2, 'new' => 1, 'from' => '2026-12-01', 'to' => '2026-12-31'])
        ->and($months['Nov 2026'])->toMatchArray(['seen' => 0, 'new' => 0])
        ->and($months['Oct 2026'])->toMatchArray(['seen' => 1, 'new' => 1]);

    $this->get(route('lab.dashboard'))->assertOk()
        ->assertSee('Dec 2026: 2 patients, 1 new')
        ->assertSee(e(route('lab.patient-list', ['from' => '2026-12-01', 'to' => '2026-12-31'])), false);
});

it('filters by doctor, tests and dates', function () {
    $names = fn (...$filter) => (new PatientVisits(...$filter))->patients()->get()->pluck('first_name')->all();
    $december = ['from' => '2026-12-01', 'to' => '2026-12-31'];

    expect($names())->toBe(['Bilal', 'Amber'])
        ->and($names(...$december))->toBe(['Bilal', 'Amber'])
        ->and($names(from: '2026-11-01', to: '2026-11-30'))->toBe([])
        ->and($names(from: '2026-12-31', to: '2026-12-01'))->toBe(['Bilal', 'Amber'])
        ->and($names((string) $this->doctor->id, [], ...$december))->toBe(['Amber'])
        ->and($names(PatientVisits::NO_DOCTOR, [], ...$december))->toBe(['Bilal'])
        ->and($names('', ['aud']))->toBe(['Amber'])
        ->and($names('', ['aud', 'abr']))->toBe(['Bilal', 'Amber'])
        ->and($names('', ['oae']))->toBe([])
        // Unknown tests and dates are ignored, not run.
        ->and($names('', ['nonsense', ['x']], '2026-13-45', "' or 1=1"))->toBe(['Bilal', 'Amber']);
});

it('gives the tests done and the totals', function () {
    $visits = new PatientVisits('', [], '2026-12-01', '2026-12-31');
    $rows = $visits->patients()->get();
    $amber = $rows->firstWhere('id', $this->amber->id);

    expect($visits->testsDone($rows))->toBe([$this->amber->id => ['PTA', 'Tympanometry'], $this->bilal->id => ['ABR']])
        ->and((int) $amber->visits)->toBe(2)
        ->and($visits->isNew($amber))->toBeFalse()
        ->and($visits->isNew($rows->firstWhere('id', $this->bilal->id)))->toBeTrue()
        ->and($visits->testTotals())->toBe(['aud' => 1, 'imp' => 1, 'abr' => 1])
        ->and($visits->doctorTotals()->pluck('total', 'name')->all())->toEqual(['Dr. Test Referrer' => 1, 'Without a doctor' => 1]);
});

it('shows the list and opens a patient from it', function () {
    $this->get(route('lab.patient-list', ['from' => '2026-12-01', 'to' => '2026-12-31', 'tests' => ['aud']]))
        ->assertOk()->assertSee('1 patient')->assertSee('Amber Sample')->assertDontSee('Bilal Sample')
        ->assertSee(route('lab.clients', ['client' => $this->amber->id]), false);

    Volt::test('pages.lab.patient-list')->assertSet('from', '2026-12-01')->assertSet('to', '2026-12-31')
        ->set('doctor', 'none')->assertSee('Bilal Sample')->assertDontSee('Amber Sample')
        ->call('month', 2)->assertSet('from', '2026-10-01')->assertSet('to', '2026-10-31')
        ->call('clear')->assertSee('Amber Sample')->assertSee('2 patients');
});

it('offers every doctor in a searchable dropdown', function () {
    Doctor::create(['lab_id' => $this->lab->id, 'name' => 'Dr. Archived Example', 'archived_at' => now()]);
    $other = $this->createLab(['code' => 'OTH']);
    app(App\Tenancy\TenantContext::class)->run($other->id, fn () => Doctor::create(['lab_id' => $other->id, 'name' => 'Dr. Other Clinic']));

    $this->get(route('lab.patient-list'))->assertOk()
        ->assertSee('choices.min.js', false)->assertSee('x-data="searchSelect(', false)
        ->assertSeeInOrder(['All doctors', 'Without a doctor', 'Dr. Test Referrer', 'Dr. Archived Example (archived)'])
        ->assertDontSee('Dr. Other Clinic');
    $this->get(route('lab.clients'))->assertOk()->assertSee('id="client-doctor-filter"', false)->assertSee('All referrers');
});

it('prints the list and downloads it for Excel', function () {
    $this->get(route('lab.patient-list.print', ['doctor' => $this->doctor->id]))
        ->assertOk()->assertSee('Referred by Dr. Test Referrer')->assertSee('Amber Sample')->assertDontSee('Bilal Sample')->assertSee('Patients per doctor');

    $response = $this->get(route('lab.patient-list.excel', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('patients-2026-12-20.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($path, $response->getContent());
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
    $zip->close();
    unlink($path);
    expect($sheet->sheetData->row)->toHaveCount(3)
        ->and((string) $sheet->sheetData->row[1]->c[1]->is->t)->toBe('Bilal')
        ->and(AuditLog::where('action', 'lab.patient_list_downloaded')->value('description'))->toContain('2 patients');
});

it('never runs a name as a formula', function () {
    $path = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($path, Xlsx::make('A/B', ['Name'], [['=1+1'], ["Tom & <Ali>\x01"], [5]]));
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
    $zip->close();
    unlink($path);

    expect((string) $sheet->sheetData->row[1]->c['t'])->toBe('inlineStr')
        ->and((string) $sheet->sheetData->row[1]->c->is->t)->toBe('=1+1')
        ->and((string) $sheet->sheetData->row[2]->c->is->t)->toBe('Tom & <Ali>')
        ->and((string) $sheet->sheetData->row[3]->c->v)->toBe('5');
});

it('never shows another lab\'s patients', function () {
    $other = $this->createLab(['code' => 'OTH']);
    $this->actingAs($this->adminOf($other));

    expect(collect(PatientVisits::months())->sum('seen'))->toBe(0);
    $this->get(route('lab.patient-list', ['doctor' => '']))->assertOk()->assertDontSee('Amber Sample')->assertSee('0 patients');
    $this->get(route('lab.patient-list.print', ['doctor' => $this->doctor->id]))->assertOk()->assertDontSee('Amber')->assertDontSee('Test Referrer');

    $this->actingAs($this->createCustomer($this->lab))->get(route('lab.patient-list.excel'))->assertForbidden();
});
