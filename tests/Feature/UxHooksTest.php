<?php

/*
 * Phase 5 behaviour (click spinners, save status, connection banners, page transitions,
 * phone layouts) runs in resources/js/ux/*. These tests pin the server-rendered hooks
 * those scripts depend on, so a markup change can't silently switch a feature off.
 */

use App\Support\Demo\SampleClinicData;
use App\Tenancy\TenantContext;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->admin = $this->adminOf($this->lab);
});

function sessionFor($lab, $patient)
{
    return app(TenantContext::class)->run($lab->id, fn () => app(SampleClinicData::class)->addSession($patient, 'aswad', now()->subDay(), 'ADM'));
}

it('marks the animated page content on app and public pages', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))
        ->assertOk()
        ->assertSee('class="app-container" data-page-content', false);

    auth()->logout();
    $this->get(route('home'))->assertOk()->assertSee('<div data-page-content>', false);
});

it('applies the phone sidebar mode before first paint', function () {
    $customer = $this->createCustomer($this->lab);

    $this->actingAs($customer)->get(route('portal.dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-navigate-once', "getAttribute('data-main-layout') === 'vertical'", "innerWidth < 769", "'close-sidebar'"], false);
});

it('shows a save status in every autosaving Diagnostic Suite panel', function (string $test, array $expected) {
    $patient = $this->createPatient($this->lab);
    sessionFor($this->lab, $patient);

    $response = $this->actingAs($this->admin)->get(route('lab.suite', [$patient, $test]))->assertOk();

    foreach ($expected as $ignore) {
        $response->assertSee('data-save-status wire:ignore data-save-ignore="'.$ignore.'"', false);
    }
})->with([
    'audiometry' => ['aud', ['switchSession,newSession,deleteSession', 'curve,showTable,scale']],
    'tympanometry' => ['imp', ['switchSession,newSession,deleteSession', 'probe,toggleTraceEdit,editingTrace']],
    'extended tests' => ['speech', ['switchSession,newSession,deleteSession', 'addRow']],
]);

it('gives the Diagnostic Suite the hooks its phone layout needs', function () {
    $patient = $this->createPatient($this->lab);
    sessionFor($this->lab, $patient);

    $this->actingAs($this->admin)->get(route('lab.suite', [$patient, 'aud']))
        ->assertSee('oto-suite-area', false)
        ->assertSee('oto-channel-col', false)
        ->assertSee('oto-stimuli-row', false)
        ->assertSee('d-none d-sm-block', false); // keyboard hint hidden on phones
});

it('makes the report designer view-only on phones', function () {
    $this->actingAs($this->admin)->get(route('lab.report-designer'))
        ->assertOk()
        ->assertSee('view-only on phones', false)
        ->assertSee('data-edit-only', false)
        ->assertSee('x-if="!locked"', false);
});

it('downloads portal PDFs in the background so the link can show a spinner', function () {
    $customer = $this->createCustomer($this->lab);
    $session = sessionFor($this->lab, $customer->patient);

    $this->actingAs($customer)->get(route('portal.reports'))
        ->assertOk()
        ->assertSee('<a data-download href="'.route('portal.reports.pdf', $session).'"', false);
});

it('lets page-header actions wrap instead of overflowing narrow screens', function () {
    $this->actingAs($this->admin)->get(route('lab.appointments'))
        ->assertOk()
        ->assertSee('gap-2 flex-shrink-0" style="max-width: 100%"', false);
});

it('ships the Phase 5 scripts and styles in the build', function () {
    $js = collect(glob(public_path('build/assets/app-*.js')))->map(fn ($f) => file_get_contents($f))->implode('');
    $css = collect(glob(public_path('build/assets/app-*.css')))->map(fn ($f) => file_get_contents($f))->implode('');

    expect($js)->toContain('oto-busy')
        ->toContain('data-save-status')
        ->toContain('oto-connection')
        ->toContain('oto-page-enter');
    expect($css)->toContain('.oto-conn-offline')
        ->toContain('.oto-spinner')
        ->toContain('#nprogress');
})->skip(fn () => ! is_file(public_path('build/manifest.json')), 'Run npm run build first.');

it('names Alt+Enter on the fullscreen button', function (string $who) {
    [$user, $page] = match ($who) {
        'lab admin' => [$this->admin, route('lab.dashboard', ['lab' => $this->lab->slug])],
        'super admin' => [\App\Models\User::factory()->superAdmin()->create(), route('ops.dashboard')],
        'patient' => [$this->createCustomer($this->lab), route('portal.dashboard', ['lab' => $this->lab->slug])],
    };

    $this->actingAs($user)->get($page)->assertOk()
        ->assertSee('id="fullscreen-button"', false)
        ->assertSee('title="Fullscreen (Alt+Enter)" aria-pressed="false" aria-keyshortcuts="Alt+Enter"', false);
})->with(['lab admin', 'super admin', 'patient']);

it('has no fullscreen button (or shortcut) on the public pages', function () {
    $this->get(route('home'))->assertOk()->assertDontSee('id="fullscreen-button"', false);
});
