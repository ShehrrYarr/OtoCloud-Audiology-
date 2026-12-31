<?php

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Offline\Laptop;
use App\Services\PersonIdGenerator;
use App\Support\ClinicClock;
use App\Support\PatientVisits;
use Livewire\Volt\Volt;
use Tests\Support\TwoPlaces;

/* The clinics are in Pakistan, 5 hours ahead of the internal clock (UTC). All people are invented. */

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab);
});

it('starts a session at the time on the clinic\'s wall, on the screen and on paper', function () {
    $this->travelTo('2026-12-30 09:07:00'); // UTC

    $suite = Volt::test('pages.lab.suite', ['patient' => $this->patient, 'test' => 'aud'])->call('newSession')
        ->assertSet('session_datetime', '2026-12-30T14:07')->assertSee('30/12/2026 2:07 PM');

    // Saving something else leaves the time alone, and a typed time is kept as typed.
    $suite->set('comments', 'Fine')->assertSet('session_datetime', '2026-12-30T14:07');
    $session = AudiologySession::sole();
    expect($session->session_datetime->toDateTimeString())->toStartWith('2026-12-30 14:07')
        ->and($this->patient->fresh()->last_session_at->toDateTimeString())->toStartWith('2026-12-30 14:07');
    $suite->set('session_datetime', '2026-12-30T08:15');
    expect($session->fresh()->session_datetime->toDateTimeString())->toBe('2026-12-30 08:15:00');

    // Moments stay in UTC inside and are only shown in Pakistan time.
    expect($session->created_at->toDateTimeString())->toBe('2026-12-30 09:07:00')
        ->and(ClinicClock::show($session->created_at)->format('Y-m-d H:i'))->toBe('2026-12-30 14:07');
});

it('is already the next day in the clinic after midnight', function () {
    $this->travelTo('2026-12-31 20:30:00'); // 1 January, 1:30 at night in Pakistan
    AudiologySession::create(['patient_id' => $this->patient->id, 'session_datetime' => ClinicClock::now()]);

    expect(app(PersonIdGenerator::class)->next($this->lab))->toBe('01012701')
        ->and(collect(PatientVisits::months())->firstWhere('seen', 1)['label'])->toBe('Jan 2027')
        ->and(ClinicClock::today())->toBe('2027-01-01');

    // A baby born this night can be registered.
    $this->patient->forceFill(['birth_date' => '2027-01-01'])->save();
    expect($this->patient->age())->toBe(0);
    Volt::test('pages.lab.clients')->set('form.birth_date', '2027-01-01')->call('save')->assertHasNoErrors('form.birth_date');
    Volt::test('pages.lab.clients')->set('form.birth_date', '2027-01-02')->call('save')->assertHasErrors('form.birth_date');
});

it('drops an appointment from the coming ones when the clinic\'s clock has passed it', function () {
    Appointment::create(['patient_id' => $this->patient->id, 'service_type' => 'consultation', 'scheduled_at' => '2026-12-30 14:00', 'status' => 'confirmed']);
    $coming = fn () => Appointment::where('scheduled_at', '>=', ClinicClock::now())->count();

    $this->travelTo('2026-12-30 08:59:00');
    expect($coming())->toBe(1);
    $this->travelTo('2026-12-30 09:01:00');
    expect($coming())->toBe(0);

    // The list keeps the whole day, until midnight in Pakistan.
    $this->travelTo('2026-12-30 18:59:00');
    Volt::test('pages.lab.appointments')->assertSee('2:00 PM');
    $this->travelTo('2026-12-30 19:01:00');
    Volt::test('pages.lab.appointments')->assertDontSee('2:00 PM');
});

it('suggests the clinic\'s time for a journal entry', function () {
    $this->travelTo('2026-12-30 20:10:00');
    Volt::test('lab.client-journal', ['patient' => $this->patient])->assertSet('recorded_at', '2026-12-31T01:10');
});

it('shows and filters the audit log by days in Pakistan', function () {
    $this->actingAs(App\Models\User::factory()->superAdmin()->create());
    AuditLog::query()->delete();
    foreach (['Late evening' => '2026-12-30 18:59:59', 'After midnight' => '2026-12-30 19:00:00', 'Next evening' => '2026-12-31 18:59:59', 'Day after' => '2026-12-31 19:00:00'] as $text => $at) {
        AuditLog::forceCreate(['action' => 'test', 'description' => $text, 'created_at' => $at]);
    }

    Volt::test('pages.super-admin.audit')->set('from', '2026-12-31')->set('to', '2026-12-31')
        ->assertSee('After midnight')->assertSee('31 Dec 2026 00:00:00')->assertSee('Next evening')
        ->assertDontSee('Late evening')->assertDontSee('Day after')
        ->set('from', 'not a day')->assertOk()->assertSee('Late evening');
});

it('keeps the same time on the website and the laptop, also for an entry of the older laptop version', function () {
    if (function_exists('xdebug_info') && in_array('develop', xdebug_info('mode'), true)) {
        $this->markTestSkipped('Switch Xdebug off for these: composer test, or XDEBUG_MODE=off.');
    }
    $this->travelTo('2026-12-30 09:00:00');
    $places = (new TwoPlaces($this, $this->lab))->connect();
    $times = fn () => AudiologySession::orderBy('session_datetime')->get()->map(fn ($s) => [$s->session_datetime->toDateTimeString(), $s->created_at->toDateTimeString()])->all();

    $places->onLaptop(function () {
        $patient = Patient::sole();
        AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => ClinicClock::now()]);
        AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => now()]); // as the older version did
    });
    $places->sync();

    $expected = [['2026-12-30 09:00:00', '2026-12-30 09:00:00'], ['2026-12-30 14:00:00', '2026-12-30 09:00:00']];
    expect($places->onWebsite($times))->toBe($expected)->and($places->onLaptop($times))->toBe($expected)
        ->and($places->onLaptop(fn () => Laptop::waiting()))->toBe(0)
        ->and($places->onLaptop(fn () => Laptop::daysWithoutContact()))->toBe(0);
});
