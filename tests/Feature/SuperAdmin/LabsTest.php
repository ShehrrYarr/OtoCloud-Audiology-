<?php

use App\Support\ClinicClock;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Lab;
use App\Models\Plan;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->ops = User::factory()->superAdmin()->create();
    $this->actingAs($this->ops);
    $this->plan = Plan::create(['name' => 'Starter', 'slug' => 'starter', 'max_patients' => 2, 'max_storage_mb' => 50]);
});

it('opens every super admin page', function (string $route) {
    $lab = $this->createLab(['code' => 'HLC']);
    $this->get(route($route, $route === 'ops.labs.show' ? $lab : []))->assertOk();
})->with(['ops.dashboard', 'ops.labs', 'ops.labs.show', 'ops.plans', 'ops.audit']);

it('keeps lab admins and customers out of the ops console', function () {
    $lab = $this->createLab(['code' => 'HLC']);

    $this->actingAs($this->adminOf($lab))->get(route('ops.labs'))->assertForbidden();
    $this->actingAs($this->createCustomer($lab))->get(route('ops.audit'))->assertForbidden();
});

it('creates a lab together with its single lab admin', function () {
    Volt::test('pages.super-admin.labs')
        ->call('create')
        ->set('lab.name', 'Audiology Center Bahawalpur')
        ->set('lab.code', 'acb')
        ->set('lab.plan_id', (string) $this->plan->id)
        ->set('lab.subscription_ends_at', today()->addYear()->toDateString())
        ->set('admin.name', 'Dr. Admin')
        ->set('admin.email', 'Admin@ACB.test')
        ->set('admin.password', 'Strong123pass')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('revealedPassword', 'Strong123pass');

    $lab = Lab::where('code', 'ACB')->sole();
    expect($lab->plan_id)->toBe($this->plan->id)
        ->and($lab->admin->email)->toBe('admin@acb.test')
        ->and(Hash::check('Strong123pass', $lab->admin->password))->toBeTrue()
        ->and(User::where('lab_id', $lab->id)->where('role', Role::LabAdmin->value)->count())->toBe(1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'lab.created', 'lab_id' => $lab->id]);
});

it('validates lab codes and admin emails', function () {
    $this->createLab(['code' => 'HLC', 'admin_email' => 'taken@example.test']);

    Volt::test('pages.super-admin.labs')
        ->call('create')
        ->set('lab.name', 'Another')
        ->set('lab.code', 'hlc')
        ->set('admin.name', 'X')
        ->set('admin.email', 'taken@example.test')
        ->set('admin.password', 'short')
        ->call('save')
        ->assertHasErrors(['lab.code', 'admin.email', 'admin.password']);

    Volt::test('pages.super-admin.labs')->call('create')->set('lab.code', 'A B')->call('save')->assertHasErrors(['lab.code' => 'regex']);
});

it('edits a lab and its admin without creating a second admin', function () {
    $lab = $this->createLab(['code' => 'HLC']);
    $admin = $this->adminOf($lab);

    Volt::test('pages.super-admin.labs')
        ->call('edit', $lab->id)
        ->assertSet('admin.email', $admin->email)
        ->assertSet('admin.password', '')
        ->set('lab.city', 'Multan')
        ->set('admin.name', 'Renamed Admin')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('revealedPassword', null);

    expect($lab->fresh()->city)->toBe('Multan')
        ->and($admin->fresh()->name)->toBe('Renamed Admin')
        ->and(Hash::check(Tests\TestCase::PASSWORD, $admin->fresh()->password))->toBeTrue()
        ->and(User::where('lab_id', $lab->id)->where('role', 'lab_admin')->count())->toBe(1);
});

it('suspends a lab, which signs its users out, then reactivates it', function () {
    $lab = $this->createLab(['code' => 'HLC']);

    Volt::test('pages.super-admin.labs')->call('toggleActive', $lab->id);
    expect($lab->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseHas('audit_logs', ['action' => 'lab.suspended', 'lab_id' => $lab->id]);

    $this->actingAs($this->adminOf($lab))->get(route('lab.dashboard'))->assertRedirect(route('shop.login', ['lab' => $lab->slug, 'as' => 'admin']));
    $this->assertGuest();

    $this->actingAs($this->ops);
    Volt::test('pages.super-admin.labs')->call('toggleActive', $lab->id);
    expect($lab->fresh()->is_active)->toBeTrue();
});

it('blocks labs whose subscription has ended', function () {
    $lab = $this->createLab(['code' => 'HLC']);
    $lab->update(['subscription_ends_at' => ClinicClock::now()->subDay()]);

    $this->post(route('logout'));
    $this->onShop($lab->fresh());
    Volt::test('pages.auth.shop-login')
        ->set('email', $this->adminOf($lab)->email)
        ->set('password', Tests\TestCase::PASSWORD)
        ->call('loginAdmin')
        ->assertHasErrors(['email'])->assertSee('subscription has ended');

    $lab->update(['subscription_ends_at' => ClinicClock::today()]);
    expect($lab->fresh()->hasAccess())->toBeTrue();
});

it('ends a subscription at midnight in Pakistan and lists it as ended from then on', function () {
    $lab = $this->createLab(['code' => 'HLC', 'name' => 'Ending Clinic']);
    $lab->update(['subscription_ends_at' => '2027-03-15']);
    $listed = fn (string $status) => str_contains(Volt::test('pages.super-admin.labs')->set('status', $status)->html(), 'Ending Clinic');

    $this->travelTo('2027-03-15 18:59:00'); // 23:59 in Pakistan
    expect($lab->fresh()->hasAccess())->toBeTrue()->and($listed('active'))->toBeTrue()->and($listed('expiring'))->toBeTrue()->and($listed('expired'))->toBeFalse();
    $this->get(route('ops.dashboard'))->assertSee('ends 15 Mar');

    $this->travelTo('2027-03-15 19:00:00'); // 00:00 in Pakistan
    expect($lab->fresh()->accessProblem())->toContain('subscription has ended')
        ->and($listed('active'))->toBeFalse()->and($listed('expiring'))->toBeFalse()->and($listed('expired'))->toBeTrue();
    $this->get(route('ops.dashboard'))->assertSee('ended 15 Mar');

    $lab->update(['subscription_ends_at' => '2028-03-15']);
    expect($lab->fresh()->hasAccess())->toBeTrue();
});

it('resets the lab admin password and signs them out', function () {
    $lab = $this->createLab(['code' => 'HLC']);

    $page = Volt::test('pages.super-admin.labs')->call('askReset', $lab->id)->call('generateNewPassword');
    $password = $page->get('revealedPassword');

    expect($password)->toMatch('/^[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}$/')
        ->and(Hash::check($password, $this->adminOf($lab)->password))->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'lab.admin_password_reset', 'lab_id' => $lab->id]);
});

it('emails the lab admin a reset link', function () {
    Notification::fake();
    $lab = $this->createLab(['code' => 'HLC']);

    Volt::test('pages.super-admin.labs')->call('askReset', $lab->id)->call('emailResetLink')->assertDispatched('toast');

    Notification::assertSentTo($this->adminOf($lab), Illuminate\Auth\Notifications\ResetPassword::class);
});

it('deletes a lab only after its code is typed, and never the demo lab', function () {
    $lab = $this->createLab(['code' => 'HLC']);
    $this->createCustomer($lab);

    Volt::test('pages.super-admin.labs')->call('askDelete', $lab->id)->set('deleteConfirm', 'nope')->call('delete')->assertHasErrors('deleteConfirm');
    expect(Lab::find($lab->id))->not->toBeNull();

    Volt::test('pages.super-admin.labs')->call('askDelete', $lab->id)->set('deleteConfirm', 'hlc')->call('delete')->assertHasNoErrors();
    expect(Lab::find($lab->id))->toBeNull()
        ->and(User::where('lab_id', $lab->id)->count())->toBe(0);
    $this->assertDatabaseHas('audit_logs', ['action' => 'lab.deleted']);

    $demo = $this->createLab(['code' => 'DEMO']);
    $demo->update(['is_demo' => true]);
    Volt::test('pages.super-admin.labs')->call('askDelete', $demo->id)->assertForbidden();
});

it('filters labs by status and plan', function () {
    $active = $this->createLab(['code' => 'AAA', 'name' => 'Alpha Lab']);
    $suspended = $this->createLab(['code' => 'BBB', 'name' => 'Beta Lab', 'is_active' => false]);
    $active->update(['plan_id' => $this->plan->id]);

    Volt::test('pages.super-admin.labs')->set('status', 'suspended')->assertSee('Beta Lab')->assertDontSee('Alpha Lab');
    Volt::test('pages.super-admin.labs')->set('planFilter', (string) $this->plan->id)->assertSee('Alpha Lab')->assertDontSee('Beta Lab');
    Volt::test('pages.super-admin.labs')->set('search', 'bbb')->assertSee('Beta Lab')->assertDontSee('Alpha Lab');
});

it('signs in as a lab admin for support and returns, logging both', function () {
    $lab = $this->createLab(['code' => 'HLC']);
    $admin = $this->adminOf($lab);

    $dashboard = route('lab.dashboard', ['lab' => $lab->slug]);
    $this->post(route('ops.impersonate', $lab))->assertRedirect($dashboard);
    $this->assertAuthenticatedAs($admin);
    $this->get($dashboard)->assertOk()->assertSee('Return to Super Admin');

    // Changes made meanwhile carry the super admin as impersonator.
    app(AuditLogger::class)->log('client.created', null, 'test');
    expect(AuditLog::latest('id')->first()->impersonator_id)->toBe($this->ops->id);

    $this->post(route('impersonation.stop'))->assertRedirect(route('ops.labs'));
    $this->assertAuthenticatedAs($this->ops);
    expect(AuditLog::whereIn('action', ['impersonation.started', 'impersonation.stopped'])->count())->toBe(2);
});

it('does not let a lab admin use impersonation routes', function () {
    $lab = $this->createLab(['code' => 'HLC']);
    $other = $this->createLab(['code' => 'LHC']);

    $this->actingAs($this->adminOf($lab))->post(route('ops.impersonate', $other))->assertForbidden();
    $this->post(route('impersonation.stop'))->assertForbidden();
    $this->assertAuthenticatedAs($this->adminOf($lab));
});

it('cannot impersonate into a suspended lab', function () {
    $lab = $this->createLab(['code' => 'HLC', 'is_active' => false]);

    $this->post(route('ops.impersonate', $lab))->assertRedirect();
    $this->assertAuthenticatedAs($this->ops);
});
