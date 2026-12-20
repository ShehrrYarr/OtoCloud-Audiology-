<?php

use App\Actions\Auth\AuthenticateCustomer;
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

function portalLogin(string $identifier, string $password = 'Secret#123')
{
    return Volt::test('pages.auth.portal-login')
        ->set('identifier', $identifier)
        ->set('password', $password)
        ->call('login');
}

it('signs a customer in with any identifier format', function (string $identifier) {
    portalLogin($identifier)->assertHasNoErrors()->assertRedirect(route('portal.dashboard'));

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

it('does not let a lab admin into the customer portal', function () {
    portalLogin('hlc.admin@example.test')->assertHasErrors('identifier');

    $this->assertGuest();
});

it('blocks customers of a suspended lab', function () {
    $this->lab->update(['is_active' => false]);

    portalLogin('aswad@example.pk')->assertHasErrors('identifier');

    $this->assertGuest();
});

it('locks the identifier out after five failed attempts', function () {
    RateLimiter::clear('login:customer:31202123456781|127.0.0.1');

    foreach (range(1, 5) as $ignored) {
        portalLogin('31202-1234567-8', 'wrong')->assertHasErrors('identifier');
    }

    portalLogin('31202-1234567-8')
        ->assertHasErrors('identifier')
        ->assertSee('Too many login attempts', escape: false);

    $this->assertGuest();
});

it('asks which lab to open when the same person has accounts at two labs', function () {
    $otherLab = $this->createLab(['code' => 'LHC']);
    $this->createCustomer($otherLab, ['email' => null, 'mobile' => null, 'cnic' => '3120212345678']);

    portalLogin('31202-1234567-8')->assertRedirect(route('portal.choose-lab'));
    $this->assertGuest();

    $pending = session(AuthenticateCustomer::PENDING_SESSION_KEY);
    expect($pending['ids'])->toHaveCount(2);

    $otherAccount = $otherLab->users()->where('role', 'customer')->first();

    Volt::test('pages.auth.choose-lab')
        ->call('choose', $otherAccount->id)
        ->assertRedirect(route('portal.dashboard'));

    $this->assertAuthenticatedAs($otherAccount);
});

it('only offers labs whose password matched', function () {
    $otherLab = $this->createLab(['code' => 'LHC']);
    $other = $this->createCustomer($otherLab, ['email' => null, 'mobile' => null, 'cnic' => '3120212345678']);
    $other->update(['password' => 'Different#999']);

    portalLogin('31202-1234567-8')->assertRedirect(route('portal.dashboard'));

    $this->assertAuthenticatedAs($this->customer);
});

it('refuses to log into an account that was not offered', function () {
    $otherLab = $this->createLab(['code' => 'LHC']);
    $stranger = $this->createCustomer($otherLab);

    session()->put(AuthenticateCustomer::PENDING_SESSION_KEY, [
        'ids' => [$this->customer->id], 'remember' => false, 'expires_at' => now()->addMinute()->timestamp,
    ]);

    Volt::test('pages.auth.choose-lab')->call('choose', $stranger->id)->assertForbidden();

    $this->assertGuest();
});

it('records the login time and an audit entry', function () {
    portalLogin('aswad@example.pk');

    expect($this->customer->fresh()->last_login_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->customer->id, 'action' => 'auth.login']);
});
