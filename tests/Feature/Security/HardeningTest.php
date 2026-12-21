<?php

use App\Enums\SessionStatus;
use App\Models\AudiologySession;
use App\Models\User;
use App\Support\Demo\SampleClinicData;
use App\Support\LabFiles;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('lab_files');
    Storage::fake('public');

    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->admin = $this->adminOf($this->lab);
    $this->other = $this->createLab(['code' => 'LHC']);
});

function putLabFile(string $path): string
{
    Storage::disk('lab_files')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));

    return $path;
}

/* ---------- Uploaded files are private ---------- */

it('stores client pictures on the private disk and links them through the authorised route', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.lab.clients')
        ->set('form.first_name', 'Safdar')->set('form.last_name', 'Ali')
        ->set('form.birth_date', '1990-01-01')->set('form.gender', 'male')
        ->set('picture', UploadedFile::fake()->image('safdar.jpg'))
        ->call('save');

    $patient = app(TenantContext::class)->run($this->lab->id, fn () => App\Models\Patient::latest('id')->first());

    Storage::disk('lab_files')->assertExists($patient->picture_path);
    Storage::disk('public')->assertMissing($patient->picture_path);
    expect($patient->pictureUrl())->toBe(route('lab-files.show', ['path' => $patient->picture_path]));
});

it('serves a lab file only to that lab, the super admin, and nobody else', function () {
    $path = putLabFile("labs/{$this->lab->id}/patients/1-abc.png");

    $this->get(route('lab-files.show', ['path' => $path]))->assertRedirect(route('home'));

    $this->actingAs($this->admin)->get(route('lab-files.show', ['path' => $path]))
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=3600, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($this->adminOf($this->other))->get(route('lab-files.show', ['path' => $path]))->assertNotFound();

    $this->actingAs(User::factory()->superAdmin()->create())->get(route('lab-files.show', ['path' => $path]))->assertOk();
});

it('lets a customer see only their own picture, their finalised sessions\' images and the lab branding', function () {
    $customer = $this->createCustomer($this->lab);
    $patient = $customer->patient;
    $stranger = $this->createPatient($this->lab);

    $own = putLabFile("labs/{$this->lab->id}/patients/{$patient->id}-own.png");
    $theirs = putLabFile("labs/{$this->lab->id}/patients/{$stranger->id}-theirs.png");
    app(TenantContext::class)->run($this->lab->id, function () use ($patient, $stranger, $own, $theirs) {
        $patient->update(['picture_path' => $own]);
        $stranger->update(['picture_path' => $theirs]);
    });

    $final = app(TenantContext::class)->run($this->lab->id, fn () => app(SampleClinicData::class)->addSession($patient, 'aswad', now()->subDay(), 'ADM'));
    $draft = app(TenantContext::class)->run($this->lab->id, fn () => AudiologySession::create([
        'patient_id' => $patient->id, 'session_datetime' => now(), 'status' => SessionStatus::Draft->value,
    ]));
    $finalImage = putLabFile("labs/{$this->lab->id}/sessions/{$final->id}/otoscopy/a.png");
    $draftImage = putLabFile("labs/{$this->lab->id}/sessions/{$draft->id}/otoscopy/b.png");
    $logo = putLabFile("labs/{$this->lab->id}/branding/logo.png");
    $asset = putLabFile("labs/{$this->lab->id}/report-assets/x.png");

    $this->actingAs($customer);
    foreach ([$own, $finalImage, $logo] as $path) {
        $this->get(route('lab-files.show', ['path' => $path]))->assertOk();
    }
    foreach ([$theirs, $draftImage, $asset] as $path) {
        $this->get(route('lab-files.show', ['path' => $path]))->assertNotFound();
    }
});

it('refuses paths outside a lab folder', function (string $path) {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get('/files/'.$path)
        ->assertNotFound();
})->with([
    'parent directory' => ['labs/1/../../.env'],
    'encoded parent' => ['labs/1/%2E%2E/%2E%2E/.env'],
    'not a lab folder' => ['labs/x/logo.png'],
]);

it('moves existing uploads off the public disk', function () {
    Storage::disk('public')->put('labs/7/branding/logo.png', 'png');
    $migration = require database_path('migrations/2026_12_21_000001_move_lab_files_to_private_disk.php');

    $migration->up();

    Storage::disk('lab_files')->assertExists('labs/7/branding/logo.png');
    Storage::disk('public')->assertMissing('labs/7/branding/logo.png');
});

/* ---------- Livewire requests re-run the page's checks ---------- */

it('stops Livewire actions as soon as the lab is suspended, not only on the next page load', function () {
    $this->actingAs($this->admin);
    $html = $this->get(route('lab.clients'))->assertOk()->getContent();

    preg_match('/wire:snapshot="([^"]+)"/', $html, $m);
    $snapshot = html_entity_decode($m[1]);

    $update = fn () => $this->postJson('/livewire/update', ['components' => [[
        'snapshot' => $snapshot, 'updates' => [], 'calls' => [],
    ]]], ['X-Livewire' => '1']);

    $update()->assertOk();

    $this->lab->update(['is_active' => false]);
    $this->actingAs($this->admin->fresh()); // a real request loads the user (and lab) afresh

    $update()->assertRedirect(route('shop.login', ['lab' => $this->lab->slug, 'as' => 'admin']));
    $this->assertGuest();
});

it('runs the role check on Livewire requests', function () {
    expect(Livewire\Livewire::getPersistentMiddleware())
        ->toContain(App\Http\Middleware\EnsureRole::class)
        ->toContain(App\Http\Middleware\EnsureLabIsActive::class);
});

/* ---------- Headers and cookies ---------- */

it('sends baseline security headers', function () {
    $this->get(route('home'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "base-uri 'self'; form-action 'self'; frame-ancestors 'self'; object-src 'none'")
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('adds HSTS on HTTPS', function () {
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

/* ---------- Shared demo ---------- */

it('keeps the demo portal patient from being deleted or losing portal access', function () {
    app(App\Support\Demo\DemoLab::class)->rebuild();
    $demoAdmin = User::where('is_demo', true)->where('role', App\Enums\Role::LabAdmin->value)->first();
    $demoCustomer = User::where('is_demo', true)->where('role', App\Enums\Role::Customer->value)->has('patient')->first();
    $patientId = $demoCustomer->patient->id;

    $this->actingAs($demoAdmin);
    Volt::test('pages.lab.clients')->call('select', $patientId)->call('delete')->assertDispatched('toast', type: 'warning');
    Volt::test('pages.lab.clients')->call('select', $patientId)->call('revokePortal')->assertDispatched('toast', type: 'warning');

    expect(App\Models\Patient::withoutGlobalScopes()->find($patientId))->not->toBeNull()
        ->and($demoCustomer->fresh())->not->toBeNull();
});

/* ---------- Sessions ---------- */

it('signs an account out of other sessions when its password changes', function () {
    $this->actingAs($this->admin)->get(route('lab.dashboard'))->assertOk();

    $this->admin->forceFill(['password' => 'Changed#123'])->save();

    // Same session, next request: the guard reloads the user, whose password no longer matches.
    Illuminate\Support\Facades\Auth::guard('web')->setUser($this->admin->fresh());
    $this->get(route('lab.dashboard'))->assertRedirect(route('shop.login', ['lab' => $this->lab->slug, 'as' => 'admin']));
    $this->assertGuest();
});

it('keeps impersonation working with session checks on', function () {
    $ops = User::factory()->superAdmin()->create();

    $dashboard = route('lab.dashboard', ['lab' => $this->lab->slug]);
    $this->actingAs($ops)->post(route('ops.impersonate', $this->lab))->assertRedirect($dashboard);
    $this->get($dashboard)->assertOk();
    $this->assertAuthenticatedAs($this->admin->fresh());

    $this->post(route('impersonation.stop'))->assertRedirect(route('ops.labs'));
    $this->get(route('ops.labs'))->assertOk();
});

it('keeps patients of a lab whose subscription has ended out, and says why on its page', function () {
    $expired = $this->createLab(['code' => 'EXP', 'name' => 'Expired Lab']);
    $expired->update(['subscription_ends_at' => today()->subDays(2)]);
    $this->createCustomer($expired, ['email' => 'p@example.test']);

    $this->get(route('shop.login', ['lab' => $expired->slug]))->assertOk()->assertSee('subscription has ended');

    $this->onShop($expired->fresh());
    Volt::test('pages.auth.shop-login')->set('identifier', 'p@example.test')->set('password', Tests\TestCase::PASSWORD)
        ->call('loginPatient')->assertHasErrors('identifier');
    $this->assertGuest();
});
