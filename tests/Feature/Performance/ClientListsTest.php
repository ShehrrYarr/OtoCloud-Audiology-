<?php

use App\Enums\SessionStatus;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Support\Demo\SampleClinicData;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
    app(TenantContext::class)->set($this->lab->id);
});

it('keeps each client\'s latest session date stored as sessions change', function () {
    $patient = $this->createPatient($this->lab);
    expect($patient->fresh()->last_session_at)->toBeNull();

    $old = AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => '2024-03-01 10:00', 'status' => SessionStatus::Final]);
    $new = AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => '2025-06-01 09:30', 'status' => SessionStatus::Draft]);
    expect($patient->fresh()->last_session_at->toDateTimeString())->toBe('2025-06-01 09:30:00');

    $new->update(['session_datetime' => '2023-01-01 08:00']);
    expect($patient->fresh()->last_session_at->toDateTimeString())->toBe('2024-03-01 10:00:00');

    $old->delete();
    $new->delete();
    expect($patient->fresh()->last_session_at)->toBeNull();
});

it('lists the most recently seen clients first in the Suite picker and print wizard', function () {
    $older = $this->createPatient($this->lab, ['first_name' => 'Older']);
    $recent = $this->createPatient($this->lab, ['first_name' => 'Recent']);
    $never = $this->createPatient($this->lab, ['first_name' => 'Never']);
    AudiologySession::create(['patient_id' => $older->id, 'session_datetime' => now()->subYear(), 'status' => SessionStatus::Final]);
    AudiologySession::create(['patient_id' => $recent->id, 'session_datetime' => now()->subDay(), 'status' => SessionStatus::Final]);

    expect(Volt::test('pages.lab.suite-picker')->instance()->patients()->pluck('first_name')->take(2)->all())->toBe(['Recent', 'Older']);
    expect(Volt::test('pages.lab.reports')->instance()->clients()->pluck('first_name')->all())->toBe(['Recent', 'Older']);
});

it('previews the newest session that has an audiogram in the report designer', function () {
    $patient = $this->createPatient($this->lab);
    $withAudiogram = app(SampleClinicData::class)->addSession($patient, 'aswad', now()->subDays(3), 'ADM');
    AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => now(), 'status' => SessionStatus::Draft]); // newer, empty

    Volt::test('pages.lab.report-designer')->assertSet('previewSessionId', $withAudiogram->id);
});

it('backfills the stored date for existing data', function () {
    $patient = $this->createPatient($this->lab);
    AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => '2022-02-02 12:00', 'status' => SessionStatus::Final]);
    Illuminate\Support\Facades\DB::table('patients')->update(['last_session_at' => null]);

    Patient::refreshLastSessionAt();

    expect($patient->fresh()->last_session_at->toDateTimeString())->toBe('2022-02-02 12:00:00');
});

it('sorts clients with the same last name by first name, in both directions', function () {
    foreach (['Bilal', 'Ahmed', 'Careem'] as $name) {
        $this->createPatient($this->lab, ['first_name' => $name, 'last_name' => 'Khan']);
    }
    $names = fn ($page) => $page->instance()->patients()->pluck('first_name')->all();

    $page = Volt::test('pages.lab.clients')->call('sortBy', 'last_name');
    expect($names($page))->toBe(['Ahmed', 'Bilal', 'Careem']);
    expect($names($page->call('sortBy', 'last_name')))->toBe(['Careem', 'Bilal', 'Ahmed']);
});

it('has the indexes that keep the busy lists fast', function () {
    expect(Schema::hasIndex('patients', ['lab_id', 'first_name', 'last_name']))->toBeTrue()
        ->and(Schema::hasIndex('patients', ['lab_id', 'referring_doctor_id', 'referred_at']))->toBeTrue()
        ->and(Schema::hasIndex('audit_logs', ['action', 'created_at']))->toBeTrue();
});
