<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->superAdmin = User::factory()->superAdmin()->create(['email' => 'ops@example.test', 'password' => 'Secret#123']);
});

it('signs a lab admin in on /login', function () {
    Volt::test('pages.auth.lab-login')
        ->set('email', 'hlc.admin@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('lab.dashboard'));

    $this->assertAuthenticatedAs($this->adminOf($this->lab));
});

it('does not let the super admin in through the lab admin screen', function () {
    Volt::test('pages.auth.lab-login')
        ->set('email', 'ops@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('signs the super admin in on the unlinked /ops/login', function () {
    Volt::test('pages.auth.ops-login')
        ->set('email', 'ops@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertRedirect(route('ops.dashboard'));

    $this->assertAuthenticatedAs($this->superAdmin);
});

it('does not let a lab admin in through /ops/login', function () {
    Volt::test('pages.auth.ops-login')
        ->set('email', 'hlc.admin@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('blocks the admin of a suspended lab', function () {
    $this->lab->update(['is_active' => false]);

    Volt::test('pages.auth.lab-login')
        ->set('email', 'hlc.admin@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('never links the super admin console from the public landing page', function () {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('/ops/login')
        ->assertDontSee('Super Admin')
        ->assertSee('Lab Admin')
        ->assertSee('Customer portal');
});

it('sends each guest to the right sign-in screen', function () {
    $this->get('/lab')->assertRedirect(route('login'));
    $this->get('/portal')->assertRedirect(route('portal.login'));
    $this->get('/ops')->assertRedirect(route('ops.login'));
});

it('emails lab admins a password reset link', function () {
    Notification::fake();

    Volt::test('pages.auth.forgot-password')->set('email', 'hlc.admin@example.test')->call('sendLink')->assertSet('sent', true);

    Notification::assertSentTo($this->adminOf($this->lab), ResetPassword::class);
});

it('does not send reset links to customers', function () {
    Notification::fake();
    $customer = $this->createCustomer($this->lab, ['email' => 'patient@example.test']);

    Volt::test('pages.auth.forgot-password')->set('email', 'patient@example.test')->call('sendLink')->assertSet('sent', true);

    Notification::assertNothingSentTo($customer);
});

it('resets a lab admin password from the emailed token', function () {
    Notification::fake();
    $admin = $this->adminOf($this->lab);

    Volt::test('pages.auth.forgot-password')->set('email', $admin->email)->call('sendLink');

    Notification::assertSentTo($admin, ResetPassword::class, function (ResetPassword $notification) use ($admin) {
        Volt::test('pages.auth.reset-password', ['token' => $notification->token])
            ->set('email', $admin->email)
            ->set('password', 'BrandNew#2027')
            ->set('password_confirmation', 'BrandNew#2027')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });

    expect(\Illuminate\Support\Facades\Hash::check('BrandNew#2027', $admin->fresh()->password))->toBeTrue();
});

it('signs out and returns to the matching sign-in screen', function () {
    $this->actingAs($this->adminOf($this->lab))->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs($this->superAdmin)->post('/logout')->assertRedirect(route('ops.login'));
});
