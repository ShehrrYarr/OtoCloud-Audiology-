<?php

use App\Models\User;
use App\Support\LabLayout;
use App\Support\Navigation;
use App\Tenancy\TenantContext;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->admin = $this->adminOf($this->lab);
});

it('gives lab admins the top bar by default', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))
        ->assertOk()
        ->assertSee('data-main-layout="horizontal"', false)
        ->assertSee('data-nav-position="static"', false)
        ->assertSee('data-layout="topbar"', false)
        ->assertSee('class="oto-topnav"', false)
        ->assertSeeInOrder(['Dashboard', 'Clients', 'Appointments', 'Audiometry', 'Tympanometry', 'Extended tests', 'Reports', 'Print wizard', 'Report designer'])
        ->assertSee('data-layout-set="sidebar"', false);
});

it('shows the lab name and code in the user menu', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))
        ->assertSeeInOrder(['dropdown-header oto-user-lab', 'Audiology Center Bahawalpur', 'Lab code HLC']);
});

it('remembers the sidebar choice from its cookie', function () {
    $this->actingAs($this->admin)
        ->withUnencryptedCookie(LabLayout::COOKIE, 'sidebar')
        ->get(route('lab.clients'))
        ->assertSee('data-main-layout="vertical"', false)
        ->assertSee('data-layout="sidebar"', false);
});

it('keeps the sidebar for the super admin and customers', function () {
    $ops = User::factory()->superAdmin()->create();
    $this->actingAs($ops)->withUnencryptedCookie(LabLayout::COOKIE, 'topbar')->get(route('ops.labs'))
        ->assertSee('data-main-layout="vertical"', false)
        ->assertDontSee('class="oto-topnav"', false)
        ->assertDontSee('data-layout-set', false);

    $this->actingAs($this->createCustomer($this->lab))->withUnencryptedCookie(LabLayout::COOKIE, 'topbar')->get(route('portal.dashboard'))
        ->assertSee('data-main-layout="vertical"', false)
        ->assertDontSee('class="oto-topnav"', false);
});

it('marks the right menu entry, including inside the Diagnostic Suite', function (string $test, string $expected) {
    $patient = $this->createPatient($this->lab);
    $this->actingAs($this->admin);
    $request = Illuminate\Http\Request::create(route('lab.suite', [$patient, $test]));
    $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
    app(TenantContext::class)->set($this->lab->id);

    $nav = Navigation::topBar($this->admin, $request);
    $active = collect($nav['links'])->where('active', true)->pluck('route')->all();

    expect($active)->toBe([$expected]);
})->with([['aud', 'lab.audiometry'], ['imp', 'lab.tympanometry'], ['speech', 'lab.modules'], ['oae', 'lab.modules']]);

it('highlights Reports and Lab settings when one of their pages is open', function () {
    $this->actingAs($this->admin);

    $this->get(route('lab.report-designer'))->assertOk()->assertSee('oto-topnav-link dropdown-toggle active', false);
    $this->get(route('lab.settings'))->assertOk()->assertSee('aria-label="Lab settings"', false);
    expect(Navigation::topBar($this->admin, Illuminate\Http\Request::create('/'))['settings']['route'])->toBe('lab.settings');
});
