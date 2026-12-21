<?php

use App\Models\User;
use App\Support\ShopUrl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->superAdmin = User::factory()->superAdmin()->create(['email' => 'ops@example.test', 'password' => 'Secret#123']);
});

function adminLogin(string $email, $lab = null)
{
    test()->onShop($lab ?? test()->lab);

    return Volt::test('pages.auth.shop-login')
        ->set('email', $email)
        ->set('password', 'Secret#123')
        ->call('loginAdmin');
}

it('signs a lab admin in on the Lab admin tab of their shop page', function () {
    adminLogin('hlc.admin@example.test')
        ->assertHasNoErrors()
        ->assertRedirect(url('audiology-center-bahawalpur/dashboard'));

    $this->assertAuthenticatedAs($this->adminOf($this->lab));
});

it('does not sign a lab admin in on another shop page', function () {
    $other = $this->createLab(['code' => 'LHC']);

    adminLogin('hlc.admin@example.test', $other)->assertHasErrors('email');

    $this->assertGuest();
});

it('does not let the super admin in through a shop page', function () {
    adminLogin('ops@example.test')->assertHasErrors('email');

    $this->assertGuest();
});

it('signs the super admin in on the unlinked /superadmin/login', function () {
    expect(route('ops.login'))->toEndWith('/superadmin/login');

    Volt::test('pages.auth.ops-login')
        ->set('email', 'ops@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertRedirect(route('ops.dashboard'));

    $this->assertAuthenticatedAs($this->superAdmin);
});

it('does not let a lab admin in through /superadmin/login', function () {
    Volt::test('pages.auth.ops-login')
        ->set('email', 'hlc.admin@example.test')
        ->set('password', 'Secret#123')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('blocks the admin of a suspended lab', function () {
    $this->lab->update(['is_active' => false]);

    adminLogin('hlc.admin@example.test')->assertHasErrors('email');

    $this->assertGuest();
});

it('never links the super admin console from the public landing page', function () {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('/superadmin')
        ->assertDontSee('Super Admin')
        ->assertSee('Lab Admin')
        ->assertSee('Customer portal');
});

it('sends each guest to the right sign-in page', function () {
    $this->get('/audiology-center-bahawalpur/clients')->assertRedirect(url('audiology-center-bahawalpur?as=admin'));
    $this->get('/audiology-center-bahawalpur/portal/results')->assertRedirect(url('audiology-center-bahawalpur'));
    $this->get('/superadmin/labs')->assertRedirect(route('ops.login'));
});

it('retires the shared sign-in pages', function () {
    $this->get('/login')->assertOk()->assertSee('Sign in from your lab’s own page');
    $this->get('/portal/login')->assertOk()->assertSee(url('your-lab-name'));
    $this->get('/lab')->assertNotFound();
    $this->get('/ops/login')->assertNotFound();
});

it('emails this shop’s lab admin a password reset link', function () {
    Notification::fake();
    $this->onShop($this->lab);

    Volt::test('pages.auth.forgot-password')->set('email', 'hlc.admin@example.test')->call('sendLink')->assertSet('sent', true);

    Notification::assertSentTo($this->adminOf($this->lab), ResetPassword::class);
});

it('does not send reset links to patients or to another shop’s admin', function () {
    Notification::fake();
    $customer = $this->createCustomer($this->lab, ['email' => 'patient@example.test']);
    $other = $this->createLab(['code' => 'LHC']);
    $this->onShop($other);

    Volt::test('pages.auth.forgot-password')->set('email', 'patient@example.test')->call('sendLink')->assertSet('sent', true);
    Volt::test('pages.auth.forgot-password')->set('email', 'hlc.admin@example.test')->call('sendLink')->assertSet('sent', true);

    Notification::assertNothingSentTo($customer);
    Notification::assertNothingSentTo($this->adminOf($this->lab));
});

it('resets a lab admin password from the emailed token', function () {
    Notification::fake();
    $admin = $this->adminOf($this->lab);
    $this->onShop($this->lab);

    Volt::test('pages.auth.forgot-password')->set('email', $admin->email)->call('sendLink');

    Notification::assertSentTo($admin, ResetPassword::class, function (ResetPassword $notification) use ($admin) {
        Volt::test('pages.auth.reset-password', ['token' => $notification->token])
            ->set('email', $admin->email)
            ->set('password', 'BrandNew#2027')
            ->set('password_confirmation', 'BrandNew#2027')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(ShopUrl::login($admin));

        return true;
    });

    expect(\Illuminate\Support\Facades\Hash::check('BrandNew#2027', $admin->fresh()->password))->toBeTrue();
});

it('signs out and returns to the matching sign-in page', function () {
    $this->actingAs($this->adminOf($this->lab))->post('/logout')->assertRedirect(url('audiology-center-bahawalpur?as=admin'));
    $this->assertGuest();

    $customer = $this->createCustomer($this->lab);
    $this->actingAs($customer->fresh())->post('/logout')->assertRedirect(url('audiology-center-bahawalpur'));

    $this->actingAs($this->superAdmin)->post('/logout')->assertRedirect(route('ops.login'));
});
