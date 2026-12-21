<?php

use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantViolation;

beforeEach(function () {
    $this->labA = $this->createLab(['code' => 'AAA']);
    $this->labB = $this->createLab(['code' => 'BBB']);
    $this->patientA = $this->createPatient($this->labA, ['first_name' => 'Alpha']);
    $this->patientB = $this->createPatient($this->labB, ['first_name' => 'Bravo']);
});

it('only returns the signed-in lab admin\'s own patients', function () {
    $this->actingAs($this->adminOf($this->labA));

    expect(Patient::pluck('first_name')->all())->toBe(['Alpha'])
        ->and(Patient::find($this->patientB->id))->toBeNull();
});

it('scopes nested clinical records to the lab too', function () {
    app(TenantContext::class)->run($this->labB->id, function () {
        $session = AudiologySession::create(['patient_id' => $this->patientB->id, 'session_datetime' => now()]);
        AudiogramPoint::create([
            'audiology_session_id' => $session->id, 'ear' => 'right', 'conduction' => 'air',
            'frequency_hz' => 1000, 'db_hl' => 30,
        ]);
    });

    $this->actingAs($this->adminOf($this->labA));

    expect(AudiologySession::count())->toBe(0)
        ->and(AudiogramPoint::count())->toBe(0);
});

it('stamps the current lab on new records', function () {
    $this->actingAs($this->adminOf($this->labA));

    $patient = Patient::factory()->create(['lab_id' => null]);

    expect($patient->lab_id)->toBe($this->labA->id);
});

it('refuses to create a record for another lab', function () {
    $this->actingAs($this->adminOf($this->labA));

    Patient::factory()->create(['lab_id' => $this->labB->id]);
})->throws(TenantViolation::class);

it('refuses to move a record into another lab', function () {
    $this->actingAs($this->adminOf($this->labA));

    $this->patientA->update(['lab_id' => $this->labB->id]);
})->throws(TenantViolation::class);

it('lets a customer view only their own patient record', function () {
    $customer = $this->createCustomer($this->labA);
    $ownPatient = Patient::withoutGlobalScopes()->where('user_id', $customer->id)->first();

    expect($customer->can('view', $ownPatient))->toBeTrue()
        ->and($customer->can('view', $this->patientA))->toBeFalse()
        ->and($customer->can('view', $this->patientB))->toBeFalse()
        ->and($customer->can('update', $ownPatient))->toBeFalse();
});

it('stops a lab admin from viewing another lab\'s patient through the policy', function () {
    $admin = $this->adminOf($this->labA);

    expect($admin->can('view', $this->patientA))->toBeTrue()
        ->and($admin->can('view', $this->patientB))->toBeFalse();
});

it('keeps each role inside its own area', function () {
    $customer = $this->createCustomer($this->labA);

    $a = $this->labA->slug;

    $this->actingAs($this->adminOf($this->labA))->get('/superadmin')->assertForbidden();
    $this->actingAs($this->adminOf($this->labA))->get("/{$a}/portal")->assertForbidden();
    $this->actingAs($customer)->get("/{$a}/dashboard")->assertForbidden();
    $this->actingAs($customer)->get('/superadmin')->assertForbidden();
});

it('keeps people signed in to one shop out of another shop\'s pages', function () {
    $b = $this->labB->slug;

    $this->actingAs($this->adminOf($this->labA))->get("/{$b}/clients")
        ->assertRedirect(route('shop.login', ['lab' => $b]));
    $this->actingAs($this->createCustomer($this->labA)->fresh())->get("/{$b}/portal")
        ->assertRedirect(route('shop.login', ['lab' => $b]));

    // Another shop's sign-in page itself still opens (to switch accounts).
    $this->get("/{$b}")->assertOk()->assertSee($this->labB->name);
});

it('shows a lab admin only their lab on the dashboard', function () {
    $this->actingAs($this->adminOf($this->labA))
        ->get('/'.$this->labA->slug.'/dashboard')
        ->assertOk()
        ->assertSee('Alpha')
        ->assertDontSee('Bravo');
});

it('signs lab users out when their lab is suspended', function () {
    $this->actingAs($this->adminOf($this->labA));
    $this->labA->update(['is_active' => false]);

    $this->get('/'.$this->labA->slug.'/dashboard')->assertRedirect(route('shop.login', ['lab' => $this->labA->slug, 'as' => 'admin']));
    $this->assertGuest();
});

it('removes a lab and all of its users and data when the lab is deleted', function () {
    $this->createCustomer($this->labA);

    $this->labA->delete();

    expect(Patient::withoutGlobalScopes()->where('lab_id', $this->labA->id)->exists())->toBeFalse()
        ->and(\App\Models\User::where('lab_id', $this->labA->id)->exists())->toBeFalse()
        ->and(Patient::withoutGlobalScopes()->where('lab_id', $this->labB->id)->count())->toBe(1);
});
