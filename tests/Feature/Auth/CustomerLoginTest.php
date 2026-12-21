<?php

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->customer = $this->createCustomer($this->lab, [
        'email' => 'aswad@example.pk',
        'mobile' => '0300-1234567',
        'cnic' => '31202-1234567-8',
    ]);
});

function portalLogin(string $identifier, string $password = 'Secret#123', $lab = null)
{
    test()->onShop($lab ?? test()->lab);

    return Volt::test('pages.auth.shop-login')
        ->set('identifier', $identifier)
        ->set('password', $password)
        ->call('loginPatient');
}

it('signs a patient in on their shop page with any identifier format', function (string $identifier) {
    portalLogin($identifier)->assertHasNoErrors()->assertRedirect(route('portal.dashboard', ['lab' => $this->lab->slug]));

    $this->assertAuthenticatedAs($this->customer);
})->with([
    'email' => 'aswad@example.pk',
    'email, mixed case' => 'Aswad@Example.PK',
    'mobile with dash' => '0300-1234567',
    'mobile plain' => '03001234567',
    'mobile international' => '+92 300 1234567',
    'CNIC with dashes' => '31202-1234567-8',
    'CNIC plain' => '3120212345678',
    'CNIC with spaces' => '31202 1234567 8',
]);

it('rejects a wrong password', function () {
    portalLogin('aswad@example.pk', 'wrong-password')->assertHasErrors('identifier');

    $this->assertGuest();
});

it('rejects an identifier that is not an email, mobile or CNIC', function () {
    portalLogin('aswad')->assertHasErrors('identifier');

    $this->assertGuest();
});

it('does not sign a lab admin in on the patient tab', function () {
    portalLogin('hlc.admin@example.test')->assertHasErrors('identifier');

    $this->assertGuest();
});

it('blocks patients of a suspended lab', function () {
    $this->lab->update(['is_active' => false]);

    portalLogin('aswad@example.pk')->assertHasErrors('identifier');

    $this->assertGuest();
});

it('locks the identifier out after five failed attempts', function () {
    RateLimiter::clear('login:customer:'.$this->lab->id.':31202123456781|127.0.0.1');

    foreach (range(1, 5) as $ignored) {
        portalLogin('31202-1234567-8', 'wrong')->assertHasErrors('identifier');
    }

    portalLogin('31202-1234567-8')
        ->assertHasErrors('identifier')
        ->assertSee('Too many login attempts', escape: false);

    $this->assertGuest();
});

it('opens the account at the shop whose page was used when a person is a patient at two labs', function () {
    $otherLab = $this->createLab(['code' => 'LHC']);
    $other = $this->createCustomer($otherLab, ['email' => null, 'mobile' => null, 'cnic' => '3120212345678']);

    portalLogin('31202-1234567-8', lab: $otherLab)->assertRedirect(route('portal.dashboard', ['lab' => $otherLab->slug]));
    $this->assertAuthenticatedAs($other);

    auth()->logout();
    portalLogin('31202-1234567-8')->assertRedirect(route('portal.dashboard', ['lab' => $this->lab->slug]));
    $this->assertAuthenticatedAs($this->customer);
});

it('does not sign a patient in on another shop page', function () {
    $otherLab = $this->createLab(['code' => 'LHC']);

    portalLogin('aswad@example.pk', lab: $otherLab)->assertHasErrors('identifier');

    $this->assertGuest();
});

it('records the login time and an audit entry', function () {
    portalLogin('aswad@example.pk');

    expect($this->customer->fresh()->last_login_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->customer->id, 'action' => 'auth.login']);
});
