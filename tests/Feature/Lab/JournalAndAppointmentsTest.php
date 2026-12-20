<?php

use App\Models\Appointment;
use App\Models\PatientJournal;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab, ['first_name' => 'Aswad', 'last_name' => 'Fatima']);
});

it('adds, edits and deletes journal entries', function () {
    $journal = Volt::test('lab.client-journal', ['patient' => $this->patient])
        ->set('entry_type', 'counseling')
        ->set('title', 'Hearing aid counselling')
        ->set('body', 'Discussed BTE options.')
        ->set('recorded_at', '2026-12-20T10:30')
        ->set('visible_to_patient', true)
        ->call('save')
        ->assertHasNoErrors();

    $entry = PatientJournal::sole();
    expect($entry)->lab_id->toBe($this->lab->id)->visible_to_patient->toBeTrue()->entry_type->value->toBe('counseling');

    $journal->call('edit', $entry->id)->set('title', 'Follow-up counselling')->call('save');
    expect($entry->fresh()->title)->toBe('Follow-up counselling');

    $journal->call('delete', $entry->id);
    expect(PatientJournal::count())->toBe(0);
});

it('requires a journal title and date', function () {
    Volt::test('lab.client-journal', ['patient' => $this->patient])
        ->set('title', '')->set('recorded_at', null)->call('save')
        ->assertHasErrors(['title', 'recorded_at']);
});

it('books, reschedules and completes an appointment', function () {
    $page = Volt::test('pages.lab.appointments')
        ->call('create', $this->patient->id)
        ->set('service_type', 'tympanometry')
        ->set('scheduled_at', now()->addDay()->format('Y-m-d\TH:i'))
        ->call('save')
        ->assertHasNoErrors();

    $appointment = Appointment::sole();
    expect($appointment)->lab_id->toBe($this->lab->id)->reference->toStartWith('APT-');
    $page->assertSee('Aswad Fatima');

    $page->call('setStatus', $appointment->id, 'completed');
    expect($appointment->fresh()->status->value)->toBe('completed');

    $page->call('delete', $appointment->id);
    expect(Appointment::count())->toBe(0);
});

it('cannot book an appointment for another lab\'s client', function () {
    $foreign = $this->createPatient($this->createLab(['code' => 'LHC']));

    Volt::test('pages.lab.appointments')
        ->set('patient_id', $foreign->id)
        ->set('scheduled_at', now()->addDay()->format('Y-m-d\TH:i'))
        ->call('save')
        ->assertHasErrors('patient_id');
});
