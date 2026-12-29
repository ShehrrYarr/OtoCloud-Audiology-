<?php

use App\Enums\SessionStatus;
use App\Models\Appointment;
use App\Models\AudiologySession;
use App\Reports\Pdf\PdfRenderer;
use App\Support\Demo\SampleClinicData;
use App\Tenancy\TenantContext;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->customer = $this->createCustomer($this->lab, ['first_name' => 'Aswad', 'last_name' => 'Fatima']);
    $this->patient = $this->customer->patient;
    $this->session = app(TenantContext::class)->run($this->lab->id, fn () => app(SampleClinicData::class)->addSession($this->patient, 'aswad', now()->subDay(), 'ADM'));
    $this->actingAs($this->customer);
});

it('opens every portal page', function (string $route) {
    $this->get(route($route))->assertOk()->assertSee('Fatima', false);
})->with(['portal.dashboard', 'portal.results', 'portal.appointments', 'portal.reports']);

it('shows the latest result with a plain-language grade', function () {
    $this->get(route('portal.dashboard'))
        ->assertSee('Latest hearing test')
        ->assertSee('34')
        ->assertSee('Mild (BSA)')
        ->assertSee('Quiet speech and conversation in noise may be hard to follow.');
});

it('shows charts, tympanograms, other tests and the audiologist\'s notes', function () {
    $this->get(route('portal.results', $this->session))
        ->assertOk()
        ->assertSee('Right ear')
        ->assertSee('<svg', false)
        ->assertSee('Type A')
        ->assertSee('DPOAE')
        ->assertSee('Notes from your audiologist');
});

it('explains the tympanogram with the sentence printed on the report', function () {
    $this->get(route('portal.results', $this->session))->assertSee('Normal Tympanogram');

    $this->session->update(['report_json' => ['text' => ['imp_right' => ['text' => 'Middle ear works well.', 'auto' => 'Normal Tympanogram']]]]);
    $this->get(route('portal.results', $this->session))->assertSee('Middle ear works well.');
});

it('toggles counselling overlays on the chart', function () {
    Volt::test('pages.portal.results', ['session' => $this->session])
        ->set('overlays', ['banana', 'evil'])
        ->assertSet('overlays', ['banana'])
        ->assertSee('oto-overlay-banana', false);
});

it('hides draft sessions from the patient', function () {
    $draft = app(TenantContext::class)->run($this->lab->id, fn () => AudiologySession::create([
        'patient_id' => $this->patient->id, 'session_datetime' => now(), 'status' => SessionStatus::Draft, 'protocol_name' => 'Unfinished draft',
    ]));

    $this->get(route('portal.results'))->assertDontSee('Unfinished draft');
    $this->get(route('portal.results', $draft))->assertNotFound();
    $this->get(route('portal.reports.preview', $draft))->assertNotFound();
});

it('never shows another patient\'s or another lab\'s sessions', function () {
    $neighbour = $this->createPatient($this->lab);
    $theirs = app(TenantContext::class)->run($this->lab->id, fn () => app(SampleClinicData::class)->addSession($neighbour, 'aswad', now(), 'ADM'));
    $otherLab = $this->createLab(['code' => 'LHC']);
    $foreign = app(TenantContext::class)->run($otherLab->id, fn () => app(SampleClinicData::class)->addSession($this->createPatient($otherLab), 'aswad', now(), 'ADM'));

    $this->get(route('portal.results', $theirs))->assertNotFound();
    $this->get(route('portal.reports.preview', $theirs))->assertNotFound();
    $this->get(route('portal.reports.pdf', $theirs))->assertNotFound();
    $this->get(route('portal.results', $foreign))->assertNotFound();
    $this->get(route('portal.reports.pdf', $foreign))->assertNotFound();
});

it('prints the report with the lab\'s default template and no template switcher', function () {
    $this->get(route('portal.reports.preview', $this->session))
        ->assertOk()
        ->assertSee('PURE TONE AUDIOGRAM')
        ->assertDontSee('template-switch', false);
});

it('downloads the PDF report', function () {
    app()->bind(PdfRenderer::class, fn () => new class implements PdfRenderer
    {
        public function render(string $html, string $orientation = 'portrait', string $size = 'a4'): string
        {
            return '%PDF-fake';
        }
    });

    $this->get(route('portal.reports.pdf', $this->session))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->assertDatabaseHas('audit_logs', ['action' => 'portal.report_pdf', 'user_id' => $this->customer->id]);
});

it('splits appointments into upcoming and past', function () {
    app(TenantContext::class)->run($this->lab->id, function () {
        Appointment::create(['patient_id' => $this->patient->id, 'service_type' => 'tympanometry', 'scheduled_at' => now()->addDays(3), 'status' => 'confirmed']);
        Appointment::create(['patient_id' => $this->patient->id, 'service_type' => 'consultation', 'scheduled_at' => now()->subMonth(), 'status' => 'completed']);
    });

    $this->get(route('portal.appointments'))->assertSeeInOrder(['Upcoming', 'Tympanometry', 'Past', 'Consultation']);
});

it('keeps lab admins out of the portal and customers out of the lab workspace', function () {
    $this->get(route('lab.clients'))->assertForbidden();
    $this->actingAs($this->adminOf($this->lab))->get(route('portal.results'))->assertForbidden();
});
