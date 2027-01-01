<?php

use App\Models\AuditLog;
use App\Models\HelperConnection;
use App\Models\OfflineClinic;
use App\Models\Patient;
use App\Models\PossibleDouble;
use App\Models\SyncHistory;
use App\Offline\ChangeLog;
use App\Offline\Laptop;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

/* PIN, setup page, the 30 days, and the pages in Lab settings. All people are invented. */

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Invented Clinic']);
    $this->clinic = OfflineClinic::of($this->lab);
    $this->clinic->setPin('274918');

    // From here on this test's app is the laptop program.
    $this->laptop = function (array $state = []) {
        config(['otocloud.offline.laptop' => true]);
        Laptop::put(['ready' => true, 'token' => 'x', 'address' => 'https://clinic.example/api/offline', 'last_contact_ms' => now()->valueOf(), ...$state]);
        app()->forgetInstance(ChangeLog::class);
    };
    $this->admin = fn () => $this->actingAs($this->adminOf($this->lab));
    $this->patient = fn (array $values = []) => app(TenantContext::class)->run($this->lab->id, fn () => $this->createPatient($this->lab, $values));
});

it('has the laptop pages on the laptop only, and the website pages on the website only', function () {
    foreach (['/setup', '/pin', '/offline/status'] as $page) {
        $this->get($page)->assertNotFound();
    }
    $this->get('/')->assertOk();

    ($this->laptop)();
    foreach (['/', '/login', '/superadmin', '/superadmin/login', '/setup', '/'.$this->lab->slug] as $page) {
        $this->get($page)->assertRedirect('/pin');
    }
    $this->get('/pin')->assertOk()->assertSee('Invented Clinic')->assertDontSee('superadmin');
    // Another website that points its name at this computer gets nothing.
    $this->get('http://evil.example/pin')->assertForbidden();
});

it('shows only the setup page until the first download is finished', function () {
    ($this->laptop)(['ready' => false]);
    $this->get('/pin')->assertRedirect('/setup');
    $this->get('/setup')->assertOk()->assertSee('Downloading');
    DB::table('offline_state')->delete();
    $this->get('/setup')->assertOk()->assertSee('Setup code');
    Volt::test('pages.offline.setup')->set('code', 'nonsense')->call('connect')->assertHasErrors('code');
});

it('opens the clinic with the PIN', function () {
    ($this->laptop)();
    Volt::test('pages.offline.pin')->set('pin', '274918')->call('login')->assertRedirect(route('lab.dashboard', ['lab' => $this->lab->slug]));
    expect(Auth::user()->is($this->adminOf($this->lab)))->toBeTrue();
    $this->get(route('lab.dashboard', ['lab' => $this->lab->slug]))->assertOk()->assertSee('OtoCloud on this laptop');
});

it('makes you wait 15 minutes after 5 wrong PINs, also after a restart, and never locks for good', function () {
    ($this->laptop)();
    $page = Volt::test('pages.offline.pin');
    foreach (range(1, 4) as $i) {
        $page->set('pin', '111222')->call('login')->assertHasErrors('pin')->assertSee((5 - $i).' ');
    }
    $page->set('pin', '111222')->call('login')->assertSee('Too many wrong PINs');

    Volt::test('pages.offline.pin')->assertSee('Try again in 15 minutes')->set('pin', '274918')->call('login')->assertNoRedirect();
    expect(Auth::check())->toBeFalse();
    $this->travel(16)->minutes();
    Volt::test('pages.offline.pin')->set('pin', '274918')->call('login')->assertRedirect();
});

it('does not open a suspended clinic', function () {
    ($this->laptop)();
    $this->lab->forceFill(['is_active' => false])->saveQuietly();
    Volt::test('pages.offline.pin')->set('pin', '274918')->call('login')->assertHasErrors('pin')->assertNoRedirect();
});

it('closes after 30 days without internet and opens again after one contact', function () {
    $patient = ($this->patient)(['first_name' => 'Known']);
    $code = app(TenantContext::class)->run($this->lab->id, fn () => HelperConnection::issue('Laptop'));
    $helper = fn () => $this->withToken(Str::after($code, '#'))->getJson('/api/helper');
    ($this->laptop)(['last_contact_ms' => now()->subDays(29)->valueOf()]);
    ($this->admin)();
    $patient->update(['first_name' => 'Allowed']);
    $this->get(route('lab.clients', ['lab' => $this->lab->slug]))->assertOk()->assertSee('Allowed')->assertSee('After 30 days OtoCloud closes on this laptop');
    $helper()->assertOk();

    ($this->laptop)(['last_contact_ms' => now()->subDays(30)->valueOf()]);
    expect(fn () => $patient->update(['first_name' => 'Too late']))->toThrow(App\Offline\OfflineTooLong::class);
    $helper()->assertForbidden()->assertExactJson(['message' => App\Offline\OfflineTooLong::MESSAGE, 'closed' => true]);
    ($this->admin)();
    $this->get(route('lab.clients', ['lab' => $this->lab->slug]))->assertRedirect();
    expect(Auth::check())->toBeFalse();
    Volt::test('pages.offline.pin')->assertSee('closed here until you connect');
    Volt::test('pages.offline.pin')->set('pin', '274918')->call('login')->assertHasErrors('pin')->assertNoRedirect();

    // Setting the clock back does not help, a contact with the website does.
    Laptop::put(['latest_seen_ms' => now()->valueOf()]);
    $this->travel(-20)->days();
    expect(Laptop::isExpired())->toBeTrue();
    ($this->laptop)(['latest_seen_ms' => now()->valueOf()]);
    Volt::test('pages.offline.pin')->set('pin', '274918')->call('login')->assertHasNoErrors()->assertRedirect();
    $helper()->assertOk();
});

it('stops without internet when the subscription ends, also when the clock is set back', function () {
    $this->travelTo('2027-03-10 08:00:00');
    $this->lab->forceFill(['subscription_ends_at' => '2027-03-15'])->saveQuietly();
    $code = app(TenantContext::class)->run($this->lab->id, fn () => HelperConnection::issue('Laptop'));
    $helper = fn () => $this->withToken(Str::after($code, '#'))->getJson('/api/helper');
    ($this->laptop)();
    $pin = fn () => Volt::test('pages.offline.pin')->set('pin', '274918')->call('login');

    $this->travelTo('2027-03-15 18:59:00'); // 23:59 in Pakistan
    Laptop::noteTime(0);
    $pin()->assertHasNoErrors()->assertRedirect();
    $this->travelTo('2027-03-15 19:00:00');
    Laptop::noteTime(0);
    $this->get(route('lab.dashboard', ['lab' => $this->lab->slug]))->assertRedirect();
    expect(Auth::check())->toBeFalse();

    foreach (['2027-03-15 19:01:00', '2027-03-11 08:00:00'] as $clock) {
        $this->travelTo($clock);
        $pin()->assertHasErrors('pin')->assertNoRedirect();
        $helper()->assertForbidden()->assertJson(['closed' => true]);
    }

    $this->lab->forceFill(['subscription_ends_at' => '2028-03-15'])->saveQuietly();
    $pin()->assertHasNoErrors()->assertRedirect();
});

it('counts the time the laptop runs, also when its clock is set back every day', function () {
    ($this->laptop)();
    Laptop::put(['latest_seen_ms' => now()->valueOf()]);
    $this->travel(-3)->days();
    foreach (range(1, 30) as $day) {
        Laptop::noteTime(86_400_000);
    }
    expect(Laptop::daysWithoutContact())->toBe(30)->and(Laptop::isExpired())->toBeTrue();
});

it('tells the helper where it is', function () {
    $code = app(TenantContext::class)->run($this->lab->id, fn () => HelperConnection::issue('Laptop'));
    ($this->laptop)();
    $this->withToken(Str::after($code, '#'))->getJson('/api/helper')->assertOk()->assertJson(['place' => 'laptop']);
});

it('lets the clinic change its PIN on the website, but not to an easy one', function () {
    ($this->admin)();
    $page = Volt::test('pages.lab.offline');
    foreach (['111111', '123456', '12345', 'abcdef'] as $bad) {
        $page->set('pin', $bad)->set('pinAgain', $bad)->call('savePin')->assertHasErrors('pin');
    }
    $page->set('pin', '730184')->set('pinAgain', '730185')->call('savePin')->assertHasErrors('pinAgain');
    $page->set('pinAgain', '730184')->call('savePin')->assertHasNoErrors()->assertSet('pin', '');
    expect(Hash::check('730184', $this->clinic->fresh()->pin_hash))->toBeTrue()
        ->and(json_encode(AuditLog::all()))->not->toContain('730184');
});

it('makes a setup code once a PIN is set and shows it once', function () {
    ($this->admin)();
    $page = Volt::test('pages.lab.offline')->call('makeCode');
    $code = $page->get('code');
    expect($code)->toContain('/api/offline#set_')->and(OfflineClinic::bySetupCode(Str::after($code, '#'))->lab_id)->toBe($this->lab->id);
    $page->assertSee($code)->call('done')->assertDontSee($code);

    $this->travel(OfflineClinic::SETUP_CODE_HOURS + 1)->hours();
    expect(OfflineClinic::bySetupCode(Str::after($code, '#')))->toBeNull();
});

it('offers the installer to real clinics when there is one, never to the demo lab', function () {
    $dir = storage_path('framework/testing/offline-'.Str::random(6));
    mkdir($dir, 0777, true);
    config(['otocloud.offline.package_dir' => $dir]);
    ($this->admin)();
    $offline = route('lab.offline', ['lab' => $this->lab->slug]);
    $installer = route('lab.offline.installer', ['lab' => $this->lab->slug]);
    $this->get($offline)->assertOk()->assertSee('not available yet')->assertDontSee('Download installer');
    $this->get($installer)->assertNotFound();

    file_put_contents("$dir/otocloud-laptop.zip", 'zip');
    file_put_contents("$dir/OtoCloud-Setup.exe", 'exe');
    file_put_contents("$dir/manifest.json", json_encode(['version' => '2027.1', 'sha256' => hash('sha256', 'zip'), 'size' => 3, 'file' => 'otocloud-laptop.zip', 'installer' => 'OtoCloud-Setup.exe']));
    $this->get($offline)->assertSee('Download installer')->assertSee('2027.1');
    $this->get($installer)->assertOk()->assertDownload('OtoCloud-Setup.exe');

    $this->lab->update(['is_demo' => true]);
    ($this->admin)();
    $this->get($offline)->assertOk()->assertSee('cannot be set up in the demo lab')->assertDontSee('Download installer');
    $this->get($installer)->assertNotFound();
    Volt::test('pages.lab.offline')->call('makeCode')->assertForbidden();
    Volt::test('pages.lab.offline')->set('pin', '730184')->set('pinAgain', '730184')->call('savePin')->assertForbidden();
    Illuminate\Support\Facades\File::deleteDirectory($dir);
});

it('lets the super admin set and reset the PIN', function () {
    $this->actingAs(App\Models\User::factory()->superAdmin()->create());
    Volt::test('pages.super-admin.lab-detail', ['lab' => $this->lab])->assertSee('Offline laptop')
        ->set('pin', '123456')->call('savePin')->assertHasErrors('pin')
        ->set('pin', '905317')->call('savePin')->assertHasNoErrors();
    expect(Hash::check('905317', $this->clinic->fresh()->pin_hash))->toBeTrue();

    $this->lab->update(['is_demo' => true]);
    Volt::test('pages.super-admin.lab-detail', ['lab' => $this->lab->fresh()])->assertDontSee('Offline laptop')->set('pin', '905318')->call('savePin')->assertForbidden();
});

it('puts an older value back from the history', function () {
    $patient = ($this->patient)(['address' => 'Old street']);
    $this->clinic->update(['set_up_at' => now(), 'last_sync_at' => now(), 'laptop_name' => 'RECEPTION', 'token_hash' => hash('sha256', 'x')]);
    app()->forgetInstance(ChangeLog::class);
    ($this->admin)();
    $patient->update(['address' => 'New street']);
    $id = DB::table('sync_records')->where(['type' => 'patient', 'row_id' => $patient->id])->value('sync_id');
    $entry = SyncHistory::create(['lab_id' => $this->lab->id, 'type' => 'patient', 'sync_id' => $id, 'field' => 'address', 'old_value' => 'Old street', 'kept_value' => 'New street', 'old_from' => 'laptop', 'old_changed_at' => now()]);

    Volt::test('pages.lab.offline')->assertSee('Old street')->assertSee('RECEPTION')->call('restore', $entry->id)->assertSee('Put back');
    expect($patient->fresh()->address)->toBe('Old street')->and($entry->fresh()->restored_at)->not->toBeNull();

    // Another clinic cannot touch it.
    $entry->update(['restored_at' => null]);
    $this->actingAs($this->adminOf($this->createLab(['code' => 'TWO'])));
    app()->forgetInstance(TenantContext::class);
    expect(fn () => Volt::test('pages.lab.offline')->call('restore', $entry->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('joins two clients from the list of possible doubles or leaves both', function () {
    $a = ($this->patient)(['first_name' => 'Unclear', 'person_id' => '1001', 'address' => null]);
    $b = ($this->patient)(['first_name' => 'Unclear', 'person_id' => '1002', 'address' => 'Somewhere']);
    ($this->admin)();
    $double = fn () => PossibleDouble::create(['lab_id' => $this->lab->id, 'patient_a_id' => $a->id, 'patient_b_id' => $b->id]);

    $first = $double();
    Volt::test('pages.lab.possible-doubles')->assertSee('1001')->assertSee('1002')->call('different', $first->id)->assertSee('No possible doubles');
    expect(Patient::count())->toBe(2);
    $first->delete();

    Volt::test('pages.lab.possible-doubles')->call('join', $double()->id, $a->id)->assertHasNoErrors()->assertSee('No possible doubles');
    $kept = Patient::sole();
    expect($kept->person_id)->toBe('1001')->and($kept->address)->toBe('Somewhere')->and($kept->previousIds())->toBe(['1002']);
    // Nobody else can be given the number by hand either.
    Volt::test('pages.lab.clients')->set('form.first_name', 'New')->set('form.person_id', '1002')->call('save')->assertHasErrors('form.person_id');
    Volt::test('pages.lab.clients')->set('form.first_name', 'New')->set('form.person_id', '100')->call('save')->assertHasNoErrors('form.person_id');
});

it('shows the way to the laptop only to clinics that have one', function () {
    ($this->admin)();
    $page = route('lab.dashboard', ['lab' => $this->lab->slug]);
    $this->get($page)->assertOk()->assertDontSee('oto-laptop-link');
    $this->clinic->update(['set_up_at' => now(), 'last_sync_at' => now()]);
    $this->get($page)->assertSee('oto-laptop-link', false);
});
