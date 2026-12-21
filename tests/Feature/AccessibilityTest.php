<?php

/*
 * WCAG 2.2 AA hooks that live in server-rendered markup. Colour contrast, focus rings and
 * error wiring are CSS/JS (checked with axe-core in the browser); these tests stop the
 * structural pieces from regressing.
 */

use App\Support\Demo\SampleClinicData;
use App\Tenancy\TenantContext;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->admin = $this->adminOf($this->lab);
});

it('offers a skip link to the main content on every shell', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))
        ->assertSeeInOrder(['href="#main-content"', 'Skip to main content', '<main class="app-wrapper" id="main-content"'], false);

    $this->actingAs($this->createCustomer($this->lab))->get(route('portal.dashboard'))
        ->assertSee('href="#main-content"', false)->assertSee('id="main-content"', false);
});

it('offers a skip link or main landmark on public and sign-in pages', function () {
    $this->get(route('home'))->assertSee('href="#main-content"', false)->assertSee('<main id="main-content"', false);
    $this->get(route('shop.login', ['lab' => $this->lab->slug]))->assertSee('<main class="account-pages" id="main-content">', false);
});

it('uses plain navigation links, named even when the sidebar shows icons only', function () {
    $this->actingAs($this->createCustomer($this->lab))->get(route('portal.dashboard'))
        ->assertDontSee('role="menu"', false)
        ->assertDontSee('role="menuitem"', false)
        ->assertSee('class="side-menu__item" aria-label="Results"', false);
});

it('names the account menu by the visible user name', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))
        ->assertSeeInOrder(['id="accountNavbarDropdown"', 'Account menu:', $this->admin->name], false);
});

it('makes the password toggle a real button with a pressed state', function (bool $shop) {
    $this->get($shop ? route('shop.login', ['lab' => $this->lab->slug]) : route('ops.login'))
        ->assertSee('<button type="button" class="input-group-text bg-transparent toggle-password" aria-label="Show password" aria-pressed="false">', false)
        ->assertDontSee('toggle-password" href="#"', false);
})->with(['shop sign-in page' => true, 'super admin sign-in' => false]);

it('announces toasts through a live region that exists before they appear', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))
        ->assertSee('class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090" role="status" aria-live="polite"', false);
});

it('labels search boxes, date pickers and tympanometry values', function () {
    $patient = $this->createPatient($this->lab);
    app(TenantContext::class)->run($this->lab->id, fn () => app(SampleClinicData::class)->addSession($patient, 'aswad', now()->subDay(), 'ADM'));
    $this->actingAs($this->admin);

    $this->get(route('lab.clients'))->assertSee('aria-label="Search clients"', false)
        ->assertSee('<label for="birth_date"', false)->assertSee('id="birth_date"', false);
    $this->get(route('lab.audiometry'))->assertSee('aria-label="Search clients"', false);
    $this->get(route('lab.suite', [$patient, 'aud']))->assertSee('for="session-datetime"', false)->assertSee('id="session-datetime"', false);
    $this->get(route('lab.suite', [$patient, 'imp']))
        ->assertSee('<label for="tv-right-volume_ml"', false)->assertSee('id="tv-right-volume_ml"', false);
});

it('exposes the audiometer toggles as pressed buttons', function () {
    $patient = $this->createPatient($this->lab);
    app(TenantContext::class)->run($this->lab->id, fn () => app(SampleClinicData::class)->addSession($patient, 'aswad', now()->subDay(), 'ADM'));
    $this->actingAs($this->admin)->get(route('lab.suite', [$patient, 'aud']))
        ->assertSee(':aria-pressed="(ch1.output === key) ? \'true\' : \'false\'"', false);
});
