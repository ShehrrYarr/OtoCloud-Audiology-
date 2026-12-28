<?php

/*
 * Every shop (lab) lives under its own slug: /{slug} is its branded sign-in page,
 * /{slug}/... its workspace and patient portal.
 */

use App\Models\Lab;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('lab_files');
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->lab->update(['address' => 'Circular Road', 'phone' => '062-2881234']);
});

it('gives each shop an address from its name', function () {
    expect($this->lab->slug)->toBe('audiology-center-bahawalpur')
        ->and(route('shop.login', ['lab' => $this->lab->slug]))->toEndWith('/audiology-center-bahawalpur')
        ->and(route('lab.clients', ['lab' => $this->lab->slug]))->toEndWith('/audiology-center-bahawalpur/clients')
        ->and(route('portal.results', ['lab' => $this->lab->slug]))->toEndWith('/audiology-center-bahawalpur/portal/results');
});

it('shows the shop’s own branding and both tabs on its sign-in page', function () {
    $this->get('/audiology-center-bahawalpur')
        ->assertOk()
        ->assertSee('Audiology Center Bahawalpur')
        ->assertSee('Circular Road')
        ->assertSee('062-2881234')
        ->assertSee('Powered by')
        ->assertSeeInOrder(['role="tab"', 'Patient', 'role="tab"', 'Lab admin'], false)
        ->assertDontSee(route('shop.logo', ['lab' => $this->lab->slug])); // no logo uploaded yet

    // ?as=admin opens the Lab admin tab (the patient panel starts hidden).
    $this->get('/audiology-center-bahawalpur?as=admin')->assertSee('&quot;tab&quot;:&quot;admin&quot;', false)
        ->assertSee('id="panel-patient" role="tabpanel" aria-labelledby="tab-patient" x-show="tab === \'patient\'"  x-cloak', false);
    $this->get('/audiology-center-bahawalpur')->assertSee('&quot;tab&quot;:&quot;patient&quot;', false);
});

it('serves only the shop’s logo publicly, for its sign-in page', function () {
    Storage::disk('lab_files')->put($path = "labs/{$this->lab->id}/branding/logo.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    $this->lab->update(['logo_path' => $path]);

    $logo = route('shop.logo', ['lab' => $this->lab->slug]);
    $this->get('/audiology-center-bahawalpur')->assertSee($logo);
    $this->get($logo)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    // A logo path pointing into another lab's folder is never served.
    $other = $this->createLab(['code' => 'LHC']);
    $other->update(['logo_path' => $path]);
    $this->get(route('shop.logo', ['lab' => $other->slug]))->assertNotFound();
});

it('answers unknown shop addresses with not found', function () {
    $this->get('/no-such-lab')->assertNotFound();
    $this->get('/no-such-lab/clients')->assertNotFound();
});

it('sends someone already signed in to this shop straight in', function () {
    $this->actingAs($this->adminOf($this->lab));
    $this->onShop($this->lab);

    Volt::test('pages.auth.shop-login')->assertRedirect(route('lab.dashboard'));
});

it('returns a patient to the shop page they asked for after signing in', function () {
    $customer = $this->createCustomer($this->lab, ['email' => 'p@example.test']);
    $results = route('portal.results', ['lab' => $this->lab->slug]);
    $this->get($results)->assertRedirect(route('shop.login', ['lab' => $this->lab->slug]));

    $this->onShop($this->lab);
    Volt::test('pages.auth.shop-login')->set('identifier', 'p@example.test')->set('password', Tests\TestCase::PASSWORD)
        ->call('loginPatient')->assertRedirect($results);
    $this->assertAuthenticatedAs($customer);
});

it('keeps OtoCloud’s own addresses away from shops', function () {
    $lab = $this->createLab(['code' => 'SAD', 'name' => 'Superadmin']);
    expect($lab->slug)->toBe('superadmin-lab');

    foreach (Lab::RESERVED_SLUGS as $reserved) {
        expect(Lab::isUsableSlug($reserved))->toBeFalse();
    }
    expect(Lab::isUsableSlug('audiology-center-bahawalpur'))->toBeTrue()
        ->and(Lab::isUsableSlug('Bad Slug'))->toBeFalse()
        ->and(Lab::isUsableSlug('double--hyphen'))->toBeFalse();
});

it('lets the super admin choose the address; renaming the lab keeps it', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    $form = fn () => Volt::test('pages.super-admin.labs')->call('edit', $this->lab->id);

    $form()->set('lab.slug', 'superadmin')->call('save')->assertHasErrors(['lab.slug' => 'not_in']);
    $form()->set('lab.slug', 'Not A Slug')->call('save')->assertHasErrors(['lab.slug' => 'regex']);
    $other = $this->createLab(['code' => 'LHC', 'name' => 'Lahore Hearing Care']);
    $form()->set('lab.slug', $other->slug)->call('save')->assertHasErrors(['lab.slug' => 'unique']);

    $form()->set('lab.name', 'Audiology Centre Bahawalpur')->call('save')->assertHasNoErrors();
    expect($this->lab->fresh()->slug)->toBe('audiology-center-bahawalpur');

    $form()->set('lab.slug', 'acb')->call('save')->assertHasNoErrors();
    expect($this->lab->fresh()->slug)->toBe('acb');
});

it('fills the address from the name when a new lab leaves it empty', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Volt::test('pages.super-admin.labs')->call('create')
        ->set('lab.name', 'Multan Hearing Clinic')->set('lab.code', 'MHC')
        ->set('admin.name', 'Admin')->set('admin.email', 'admin@mhc.test')
        ->call('save')->assertHasNoErrors();

    expect(Lab::where('code', 'MHC')->value('slug'))->toBe('multan-hearing-clinic');
});

it('keeps the shop in links built during Livewire actions', function () {
    $this->actingAs($this->adminOf($this->lab));
    $html = $this->get(route('lab.clients'))->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $html, $m);

    // A fresh URL generator, as on a real separate request.
    \Illuminate\Support\Facades\URL::defaults(['lab' => 'stale-value']);

    $response = $this->postJson('/livewire/update', ['components' => [[
        'snapshot' => html_entity_decode($m[1]), 'updates' => [], 'calls' => [['path' => '', 'method' => 'sortBy', 'params' => ['last_name']]],
    ]]], ['X-Livewire' => '1'])->assertOk();

    expect($response->json('components.0.effects.html'))->toContain('/audiology-center-bahawalpur/dashboard')
        ->not->toContain('stale-value');
});

it('points Livewire at its update endpoint under the app’s sub-path', function () {
    // Under Apache "Alias /oca", PHP sees SCRIPT_NAME=/oca/index.php, so the base URL is /oca.
    $request = Illuminate\Http\Request::create('http://example.test/oca/', 'GET', server: [
        'SCRIPT_NAME' => '/oca/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
    ]);
    app()->instance('request', $request);
    expect($request->getBaseUrl())->toBe('/oca');

    expect(app('livewire')->getUpdateUri())->toBe('/oca/livewire/update');
});
