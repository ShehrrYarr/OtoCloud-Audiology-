<?php

use App\Models\OfflineClinic;
use App\Offline\ChangeLog;
use App\Offline\Laptop;

/* The page itself decides when to switch (resources/js/ux/laptop-switch.js); here: what it is given. */

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Invented Clinic']);
    OfflineClinic::of($this->lab)->setPin('274918');
});

it('offers the automatic switch in the setup guide, but not in the demo lab', function () {
    $this->actingAs($this->adminOf($this->lab))->get(route('lab.offline'))->assertOk()
        ->assertSee('This computer is the clinic\'s laptop', false)->assertSee('x-data="laptopSwitch"', false);

    $this->lab->forceFill(['is_demo' => true])->save();
    $this->actingAs($this->adminOf($this->lab)->fresh())->get(route('lab.offline'))->assertOk()->assertDontSee('laptopSwitch', false);
});

it('tells the website which computer it is when coming back from the laptop', function () {
    $this->actingAs($this->adminOf($this->lab));
    config(['otocloud.offline.laptop' => true]);
    Laptop::put(['ready' => true, 'token' => 'x', 'address' => 'https://clinic.example/api/offline', 'last_contact_ms' => now()->valueOf()]);
    app()->forgetInstance(ChangeLog::class);

    $this->get(route('lab.dashboard'))->assertOk()->assertSee('#oto-laptop', false)->assertSee('name="oto-laptop"', false)->assertDontSee('oto-laptop-link', false)
        // The new pages work there too.
        ->assertSee('Patients per month');
    $this->get(route('lab.patient-list'))->assertOk();
    $this->get(route('lab.patient-list.excel'))->assertOk();
    $this->postJson(route('lab.reports.paper'), ['paper' => 'plain', 'top' => 30, 'bottom' => 30])->assertOk();
});

it('keeps the small helper script away from everything but opening pages', function () {
    $script = file_get_contents(public_path('laptop-switch-sw.js'));

    expect($script)->toContain("request.mode !== 'navigate'", "request.method !== 'GET'")
        ->not->toContain('caches.')
        ->not->toContain('importScripts');
});
