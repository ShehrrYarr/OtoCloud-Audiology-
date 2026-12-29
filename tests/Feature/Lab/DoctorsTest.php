<?php

/*
 * Referring doctors: each lab's own list (Lab settings › Referring doctors), the client
 * form's "Referred by" with quick add, and where referrals show up.
 */

use App\Models\Doctor;
use App\Models\Patient;
use App\Reports\ReportContext;
use App\Support\Demo\SampleClinicData;
use App\Support\DoctorNames;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantViolation;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->actingAs($this->adminOf($this->lab));
});

function doctorIn($lab, array $attributes = []): Doctor
{
    return app(TenantContext::class)->run($lab->id, fn () => Doctor::create(['name' => 'Dr. Ahmed Raza Khan', ...$attributes]));
}

/* ---------- Names ---------- */

it('compares names without titles, dots or case', function () {
    expect(DoctorNames::key('Prof. Dr.  Ahmed-Raza KHAN'))->toBe('ahmed raza khan')
        ->and(DoctorNames::key('Abdul Hakeem'))->toBe('abdul hakeem');

    doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan']);
    doctorIn($this->lab, ['name' => 'Dr. Sadia Malik']);

    expect(DoctorNames::similar('dr ahmed raza khan')->pluck('name')->all())->toBe(['Dr. Ahmed Raza Khan'])
        ->and(DoctorNames::similar('Ahmad Raza Khan')->count())->toBe(1)       // typo
        ->and(DoctorNames::similar('Ahmed Khan')->count())->toBe(1)            // shorter form
        ->and(DoctorNames::similar('ahmad raza')->count())->toBe(1)            // shorter form with a typo
        ->and(DoctorNames::similar('Dr. Ahmed Ali')->count())->toBe(0)         // different person
        ->and(DoctorNames::similar('Sadia Khan')->count())->toBe(0)
        ->and(DoctorNames::similar('Dr. Nadia Qureshi')->count())->toBe(0);
});

/* ---------- Doctors page ---------- */

it('adds a doctor with every detail and logs it', function () {
    Volt::test('pages.lab.doctors')
        ->call('create')
        ->set('form.name', '  Dr.   Sadia   Malik ')
        ->set('form.specialty', 'other')
        ->set('form.specialty_other', 'Paediatric neurologist')
        ->set('form.hospital', 'Children Hospital')
        ->set('form.city', 'Bahawalpur')
        ->set('form.phone', '0301 7810022')
        ->set('form.email', 'Sadia@Example.PK')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('similar', []);

    $doctor = Doctor::sole();
    expect($doctor->only(['name', 'search_key', 'specialty', 'hospital', 'city', 'phone', 'email', 'lab_id']))->toBe([
        'name' => 'Dr. Sadia Malik', 'search_key' => 'sadia malik', 'specialty' => 'Paediatric neurologist',
        'hospital' => 'Children Hospital', 'city' => 'Bahawalpur', 'phone' => '+923017810022', 'email' => 'sadia@example.pk',
        'lab_id' => $this->lab->id,
    ]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.created', 'lab_id' => $this->lab->id]);

    Volt::test('pages.lab.doctors')->call('edit', $doctor->id)
        ->assertSet('form.specialty', 'other')->assertSet('form.specialty_other', 'Paediatric neurologist')
        ->assertSet('form.phone', '0301-7810022');
});

it('validates a doctor', function () {
    Volt::test('pages.lab.doctors')->call('create')
        ->set('form.name', 'Dr')
        ->set('form.specialty', 'other')
        ->set('form.phone', '12345')
        ->set('form.email', 'not-an-email')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.specialty_other', 'form.phone', 'form.email']);
});

it('warns about a similar doctor once, then adds anyway on request', function () {
    $existing = doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan', 'specialty' => 'ENT specialist']);

    $page = Volt::test('pages.lab.doctors')->call('create')
        ->set('form.name', 'Ahmed Raza Khan')
        ->call('save')
        ->assertSee('A similar doctor is already in your list')
        ->assertSee('Add anyway');
    expect(Doctor::count())->toBe(1)
        ->and($page->get('similar')[0]['id'])->toBe($existing->id);

    $page->call('save')->assertHasNoErrors();
    expect(Doctor::count())->toBe(2);
});

it('offers to edit the similar doctor instead', function () {
    $existing = doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan']);

    Volt::test('pages.lab.doctors')->call('create')
        ->set('form.name', 'dr ahmed raza khan')->call('save')
        ->call('openSimilar', $existing->id)
        ->assertSet('form.name', 'Dr. Ahmed Raza Khan')
        ->assertSet('similar', []);
});

it('lists doctors with how many clients each referred, searchable without titles', function () {
    $raza = doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan', 'hospital' => 'Bahawal Victoria Hospital']);
    doctorIn($this->lab, ['name' => 'Dr. Sadia Malik']);
    $this->createPatient($this->lab, ['referring_doctor_id' => $raza->id]);
    $this->createPatient($this->lab, ['referring_doctor_id' => $raza->id]);

    Volt::test('pages.lab.doctors')
        ->assertSee('Dr. Ahmed Raza Khan')->assertSee('Dr. Sadia Malik')
        ->assertSee(route('lab.clients', ['doctor' => $raza->id]), false)
        ->set('search', 'dr raza')->assertSee('Dr. Ahmed Raza Khan')->assertDontSee('Dr. Sadia Malik')
        ->set('search', 'victoria')->assertSee('Dr. Ahmed Raza Khan');

    $this->get(route('lab.doctors'))->assertOk()->assertSee('Referring doctors');
});

it('deletes a doctor without referrals but archives one with referrals, and restores it', function () {
    $unused = doctorIn($this->lab, ['name' => 'Dr. Unused Doctor']);
    $used = doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan']);
    $patient = $this->createPatient($this->lab, ['referring_doctor_id' => $used->id]);

    $page = Volt::test('pages.lab.doctors')->call('delete', $unused->id)->call('delete', $used->id);

    expect(Doctor::find($unused->id))->toBeNull()
        ->and($used->fresh()->isArchived())->toBeTrue()
        ->and($patient->fresh()->referring_doctor_id)->toBe($used->id);
    $page->assertDontSee('Dr. Ahmed Raza Khan')->set('archived', true)->assertSee('Dr. Ahmed Raza Khan');

    $page->call('restore', $used->id);
    expect($used->fresh()->isArchived())->toBeFalse();
    $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.archived']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.deleted']);
});

it('keeps each lab’s doctors to itself', function () {
    $other = $this->createLab(['code' => 'LHC']);
    $theirs = doctorIn($other, ['name' => 'Dr. Other Lab']);

    Volt::test('pages.lab.doctors')->assertDontSee('Dr. Other Lab');
    expect(fn () => Volt::test('pages.lab.doctors')->call('edit', $theirs->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(fn () => Volt::test('pages.lab.doctors')->call('delete', $theirs->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(Doctor::withoutGlobalScopes()->find($theirs->id))->not->toBeNull();
});

it('is for lab admins only', function () {
    $customer = $this->createCustomer($this->lab);

    $this->actingAs($customer->fresh())->get(route('lab.doctors'))->assertForbidden();
});

/* ---------- Referred by on the client form ---------- */

it('saves the referring doctor on a client and when it was set', function () {
    $doctor = doctorIn($this->lab);
    $patient = $this->createPatient($this->lab);

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])
        ->set('form.referring_doctor_id', $doctor->id)
        ->call('save')
        ->assertHasNoErrors();

    $patient->refresh();
    expect($patient->referring_doctor_id)->toBe($doctor->id)
        ->and($patient->referred_at)->not->toBeNull();

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])
        ->assertSet('form.referring_doctor_id', $doctor->id)
        ->set('form.referring_doctor_id', null)->call('save');
    expect($patient->fresh()->only(['referring_doctor_id', 'referred_at']))->toBe(['referring_doctor_id' => null, 'referred_at' => null]);
});

it('refuses another lab’s doctor as the referrer', function () {
    $theirs = doctorIn($this->createLab(['code' => 'LHC']), ['name' => 'Dr. Other Lab']);
    $patient = $this->createPatient($this->lab);

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])
        ->set('form.referring_doctor_id', $theirs->id)->call('save')
        ->assertHasErrors('form.referring_doctor_id');

    // Even bypassing the form, the model refuses it.
    expect(fn () => app(TenantContext::class)->run($this->lab->id, fn () => $patient->update(['referring_doctor_id' => $theirs->id])))
        ->toThrow(TenantViolation::class);
});

it('keeps an archived doctor on their clients but does not let them be chosen anew', function () {
    $doctor = doctorIn($this->lab, ['archived_at' => now()]);
    $referred = $this->createPatient($this->lab, ['referring_doctor_id' => $doctor->id]);
    $other = $this->createPatient($this->lab);

    Volt::test('pages.lab.clients', ['selectedId' => $referred->id])
        ->assertSee('Archived doctor')
        ->set('form.city', 'Lodhran')->call('save')->assertHasNoErrors();

    Volt::test('pages.lab.clients', ['selectedId' => $other->id])
        ->set('form.referring_doctor_id', $doctor->id)->call('save')
        ->assertHasErrors('form.referring_doctor_id');
});

it('adds a doctor from the client form, warning about look-alikes first', function () {
    doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan']);
    $page = Volt::test('pages.lab.clients');

    $similar = $page->instance()->quickAddDoctor('ahmed raza khan');
    expect($similar)->toHaveKey('similar')->and($similar['similar'][0]['name'])->toBe('Dr. Ahmed Raza Khan')
        ->and(Doctor::count())->toBe(1);

    $added = $page->instance()->quickAddDoctor('Ahmed Raza Khan', true);
    expect($added['doctor']['name'])->toBe('Ahmed Raza Khan')->and(Doctor::count())->toBe(2);

    $fresh = $page->instance()->quickAddDoctor('  Dr.   Nadia Qureshi ');
    expect($fresh['doctor'])->toMatchArray(['name' => 'Dr. Nadia Qureshi', 'key' => 'nadia qureshi', 'archived' => false]);

    expect($page->instance()->quickAddDoctor('Dr'))->toHaveKey('error');
    $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.created']);
});

it('filters the client list by referring doctor', function () {
    $raza = doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan']);
    $this->createPatient($this->lab, ['first_name' => 'Referred', 'last_name' => 'Client', 'referring_doctor_id' => $raza->id]);
    $this->createPatient($this->lab, ['first_name' => 'Walkin', 'last_name' => 'Client']);

    // The link from the doctors list and the dashboard.
    $this->get(route('lab.clients', ['doctor' => $raza->id]))->assertOk()
        ->assertSee('Referred')->assertDontSee('Walkin')
        ->assertSee('<option value="'.$raza->id.'"', false);

    Volt::test('pages.lab.clients')
        ->set('doctorFilter', (string) $raza->id)->assertSee('Referred')->assertDontSee('Walkin')
        ->set('doctorFilter', '')->assertSee('Walkin');
});

/* ---------- Dashboard, portal, reports ---------- */

it('shows the top referring doctors of the last 90 days on the dashboard', function () {
    $raza = doctorIn($this->lab, ['name' => 'Dr. Ahmed Raza Khan']);
    $old = doctorIn($this->lab, ['name' => 'Dr. Long Ago']);
    foreach ([1, 2] as $i) {
        $this->createPatient($this->lab, ['referring_doctor_id' => $raza->id]);
    }
    $this->createPatient($this->lab, ['referring_doctor_id' => $old->id])->forceFill(['referred_at' => now()->subDays(120)])->saveQuietly();

    Volt::test('pages.lab.dashboard')
        ->assertSee('Top referring doctors')
        ->assertSeeInOrder(['Dr. Ahmed Raza Khan', '2 clients'])
        ->assertDontSee('Dr. Long Ago');
});

it('shows patients who referred them, without the doctor’s contact details', function () {
    $doctor = doctorIn($this->lab, ['name' => 'Dr. Sadia Malik', 'specialty' => 'Paediatrician', 'hospital' => 'Children Hospital', 'phone' => '0301-7810022']);
    $customer = $this->createCustomer($this->lab, ['referring_doctor_id' => $doctor->id]);

    $this->actingAs($customer->fresh())->get(route('portal.dashboard'))
        ->assertOk()
        ->assertSee('Referred by')->assertSee('Dr. Sadia Malik')->assertSee('Paediatrician · Children Hospital')
        ->assertDontSee('0301-7810022');
});

it('prints the referring doctor where a template has the Referred by block', function () {
    $doctor = doctorIn($this->lab, ['name' => 'Dr. Sadia Malik', 'specialty' => 'Paediatrician', 'hospital' => 'Children Hospital']);
    $patient = $this->createPatient($this->lab, ['first_name' => 'Aswad', 'referring_doctor_id' => $doctor->id]);
    $session = app(SampleClinicData::class)->addSession($patient, 'aswad', now()->subDay(), 'ADM');

    // The built-in reports no longer have it.
    foreach (['audiogram', 'tympanogram', 'combined', 'full'] as $template) {
        $this->get(route('lab.reports.preview', [$session, 'template' => $template]))->assertOk()->assertDontSee('Referred by:');
    }

    $block = ['id' => 'r', 'type' => 'referral', 'x' => 0, 'y' => 0, 'w' => 190, 'h' => 5, 'options' => []];
    $print = fn ($session) => app(App\Reports\BlockRenderer::class)->render($block, ReportContext::forSession($session->fresh()));
    expect($print($session))->toContain('Referred by:')->toContain('Dr. Sadia Malik')->toContain('Paediatrician, Children Hospital');

    $walkIn = app(SampleClinicData::class)->addSession($this->createPatient($this->lab), 'normal', now()->subDay(), 'ADM');
    expect($print($walkIn))->not->toContain('Referred by:');

    expect(app(App\Reports\BlockRenderer::class)->render(
        ['id' => 'r', 'type' => 'referral', 'x' => 0, 'y' => 0, 'w' => 190, 'h' => 5, 'options' => []],
        tap(ReportContext::blank($this->lab), fn ($c) => $c->design = true),
    ))->toContain('Referred by:');
});

it('seeds sample doctors and referrals', function () {
    // The seeder creates its own HLC lab and logs as nobody.
    $this->app['auth']->forgetGuards();
    $this->lab->delete();
    $this->seed();
    $lab = App\Models\Lab::where('code', 'HLC')->firstOrFail();

    app(TenantContext::class)->run($lab->id, function () {
        expect(Doctor::count())->toBe(count(SampleClinicData::DOCTORS))
            ->and(Doctor::whereNotNull('archived_at')->count())->toBe(1)
            ->and(Patient::where('person_id', '04121701')->first()->referringDoctor->name)->toBe('Dr. Sadia Malik')
            ->and(Patient::whereNotNull('referring_doctor_id')->where('referred_at', '>=', now()->subDays(90))->count())->toBeGreaterThan(0);
    });
});
