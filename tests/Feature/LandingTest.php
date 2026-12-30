<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Demo\DemoLab;

it('shows the product tour with real screenshots that exist', function () {
    $response = $this->get('/')->assertOk()->assertSee('Product tour')->assertSee('How it works')->assertSee('FAQ');

    foreach (['audiometry', 'tympanometry', 'abr', 'oae', 'extended', 'clients', 'designer', 'report', 'portal'] as $shot) {
        $response->assertSee("images/landing/{$shot}.jpg", false);
        expect(public_path("images/landing/{$shot}.jpg"))->toBeFile();
    }
});

it('says how ABR and OAE arrive, and that everything else is typed', function () {
    $this->get('/')->assertSee('ABR and OAE, straight from your Sentiero')->assertSee('OtoCloud Helper')->assertSee('entered by hand')
        ->assertDontSee('Results are entered manually by the clinic');
});

it('offers exactly two ways in and two one-click demos, never the super admin console', function () {
    app(DemoLab::class)->rebuild();
    $demo = \App\Models\Lab::where('is_demo', true)->value('slug');
    $html = $this->get('/')->getContent();

    // Shared sign-in pages are retired, so the sign-in links open the demo lab's own page.
    expect($html)->toContain(route('demo.login', 'lab-admin'))
        ->toContain(route('demo.login', 'customer'))
        ->toContain(e(route('shop.login', ['lab' => $demo, 'as' => 'admin'])))
        ->toContain('href="'.route('shop.login', ['lab' => $demo]).'"')
        ->not->toContain('/superadmin')
        ->not->toContain('Super Admin')
        ->not->toContain('super admin');
});

it('signs straight into each demo from the landing page', function (string $role, string $home) {
    app(DemoLab::class)->rebuild();

    $target = route($home, ['lab' => \App\Models\Lab::where('is_demo', true)->value('slug')]);
    $this->post(route('demo.login', $role))->assertRedirect($target);
    $this->assertAuthenticated();
    expect(auth()->user()->is_demo)->toBeTrue();
    $this->get($target)->assertOk()->assertSee('demo lab');
})->with([['lab-admin', 'lab.dashboard'], ['customer', 'portal.dashboard']]);

it('has no demo for the super admin', function () {
    $this->post(route('demo.login', 'super-admin'))->assertNotFound();
    expect(User::where('role', Role::SuperAdmin->value)->where('is_demo', true)->exists())->toBeFalse();
});
