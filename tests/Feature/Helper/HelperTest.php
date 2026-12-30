<?php

use App\DeviceTests\ClientMatcher;
use App\Models\AudiologySession;
use App\Models\AuditLog;
use App\Models\DeviceTest;
use App\Models\HelperConnection;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

/* The OtoCloud Helper's uploads, client matching and the waiting list. All people here are invented. */

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->asLab = fn (Closure $do, $lab = null) => app(TenantContext::class)->run(($lab ?? $this->lab)->id, $do);
    $this->code = ($this->asLab)(fn () => HelperConnection::issue('Clinic laptop'));
    $this->token = Str::after($this->code, '#');
    $this->client = $this->createPatient($this->lab, ['person_id' => '12345678', 'first_name' => 'Test', 'last_name' => 'Person', 'birth_date' => '1990-05-04']);
    $this->send = fn (array ...$tests) => $this->withToken($this->token)->postJson('/api/helper/tests', ['tests' => $tests]);
});

function abrTest(array $changes = []): array
{
    return array_replace_recursive([
        'id' => (string) Str::uuid(), 'type' => 'abr', 'ear' => 'right', 'tested_at' => '2026-12-29T10:15:00', 'duration_s' => 90, 'result_code' => 0, 'preset' => 'TEST',
        'device' => ['model' => 'Sentiero Test', 'firmware' => '1.0', 'serial' => '1'],
        'patient' => ['number' => '12345678', 'first_name' => 'Test', 'last_name' => 'Person', 'birth_date' => '1990-05-04'],
        'abr' => ['sample_rate' => 16000, 'plot_end' => 240, 'rate_hz' => 20.1, 'stimulus_code' => 1, 'polarity_code' => 1, 'max_frames' => 2000, 'traces' => [[
            'level' => 80, 'masking' => 0, 'frames' => 2000, 'rejected_frames' => 3, 'impedances' => [2, 3], 'residual_noise' => 20, 'scale' => 0.5,
            'samples' => array_fill(0, 256, -3), 'marks' => [['wave' => 'V', 'ms' => 5.6, 'placed_by' => 'device']],
        ]]],
    ], $changes);
}

function teoaeTest(array $changes = []): array
{
    $test = abrTest(['type' => 'teoae', 'ear' => 'left']);
    unset($test['abr']);
    $wave = ['scale' => 1.5, 'samples' => array_fill(0, 208, 5)];

    return array_replace_recursive($test, ['teoae' => [
        'sample_rate' => 16000, 'bin_hz' => 125, 'waves' => [$wave, $wave], 'signal_bins' => array_fill(0, 64, 9), 'noise_bins' => array_fill(0, 64, 2),
        'artefact' => 12, 'stability' => 97, 'frames' => 500, 'signal' => 10, 'noise' => 4,
    ]], $changes);
}

// ---- signing in ----

it('knows the lab of a connection code and stores only its hash', function () {
    expect($this->code)->toStartWith(url('/api/helper').'#otc_');
    expect(HelperConnection::withoutGlobalScopes()->first()->getAttributes())->not->toContain($this->token);

    $this->withToken($this->token)->getJson('/api/helper')->assertOk()->assertExactJson(['lab' => $this->lab->name]);
    expect(HelperConnection::withoutGlobalScopes()->first()->last_used_at)->not->toBeNull();
});

it('refuses missing, wrong and withdrawn codes', function () {
    $this->getJson('/api/helper')->assertUnauthorized();
    $this->withToken('otc_wrong')->postJson('/api/helper/tests', ['tests' => [abrTest()]])->assertUnauthorized();

    HelperConnection::withoutGlobalScopes()->delete();
    ($this->send)(abrTest())->assertUnauthorized();
    expect(DeviceTest::withoutGlobalScopes()->count())->toBe(0);
});

it('refuses a suspended lab', function () {
    $this->lab->update(['is_active' => false]);
    ($this->send)(abrTest())->assertForbidden();
});

it('takes no patient data over an unprotected connection', function () {
    $this->withToken($this->token)->postJson('http://clinic.example.com/api/helper/tests', ['tests' => [abrTest()]])->assertForbidden();
    $this->withToken($this->token)->postJson('https://clinic.example.com/api/helper/tests', ['tests' => [abrTest()]])->assertOk();
});

it('limits how often a computer can ask', function () {
    foreach (range(1, 60) as $i) {
        $this->getJson('/api/helper');
    }
    $this->getJson('/api/helper')->assertTooManyRequests();
});

// ---- receiving ----

it('files a test automatically when number, name and birth date all match one client', function () {
    $response = ($this->send)($sent = abrTest(), teoaeTest())->assertOk()->assertExactJson(['results' => ['filed', 'filed']]);
    expect($response->content())->not->toContain('Person');

    $session = AudiologySession::withoutGlobalScopes()->sole();
    expect($session->patient_id)->toBe($this->client->id)
        ->and($session->session_datetime->toDateTimeString())->toBe('2026-12-29 10:15:00')
        ->and($session->deviceTests()->count())->toBe(2);

    $test = $session->deviceTests()->where('type', 'abr')->sole();
    expect($test->filed_by)->toBe('auto')->and($test->payload_json['abr'])->toBe($sent['abr'])->and($test->payload_json)->not->toHaveKey('patient');
    expect(AuditLog::where('action', 'device_test.received')->sole()->lab_id)->toBe($this->lab->id);
    expect(app(TenantContext::class)->id())->toBeNull(); // the lab does not stay set after the request
});

it('uses the session the client already has on that day', function () {
    $session = ($this->asLab)(fn () => AudiologySession::create(['patient_id' => $this->client->id, 'session_datetime' => '2026-12-29 09:00']));
    ($this->send)(abrTest());
    expect(DeviceTest::withoutGlobalScopes()->sole()->audiology_session_id)->toBe($session->id);
});

it('lets the test wait when anything about the person differs', function (array $patient) {
    ($this->send)(abrTest(['patient' => $patient]))->assertExactJson(['results' => ['waiting']]);
    expect(DeviceTest::withoutGlobalScopes()->sole()->patient_id)->toBeNull()->and(AudiologySession::withoutGlobalScopes()->count())->toBe(0);
})->with([
    'number' => [['number' => '12345679']], 'no number' => [['number' => null]],
    'name' => [['first_name' => 'Tess']], 'no name' => [['first_name' => null, 'last_name' => '']],
    'birth date' => [['birth_date' => '1990-05-05']], 'no birth date' => [['birth_date' => null]],
]);

it('matches by CNIC too, but not when two clients share everything', function () {
    foreach ([1, 2] as $round) {
        $this->createPatient($this->lab, ['cnic' => '3120212345678', 'first_name' => 'Sana', 'last_name' => 'Bibi', 'birth_date' => '2020-01-02']);
        ($this->send)(abrTest(['patient' => ['number' => '3120212345678', 'first_name' => ' sana', 'last_name' => 'BIBI', 'birth_date' => '2020-01-02']]))
            ->assertExactJson(['results' => [$round === 1 ? 'filed' : 'waiting']]);
    }
});

it('never looks at another lab\'s clients', function () {
    $other = $this->createLab(['code' => 'OTH']);
    $this->createPatient($other, ['person_id' => '777', 'first_name' => 'Far', 'last_name' => 'Away', 'birth_date' => '2000-01-01']);
    ($this->send)(abrTest(['patient' => ['number' => '777', 'first_name' => 'Far', 'last_name' => 'Away', 'birth_date' => '2000-01-01']]))->assertExactJson(['results' => ['waiting']]);

    $test = DeviceTest::withoutGlobalScopes()->sole();
    expect($test->lab_id)->toBe($this->lab->id);
    expect(($this->asLab)(fn () => app(ClientMatcher::class)->suggestions($test)))->toBeEmpty();
});

it('keeps a test once, however often it is sent', function () {
    $test = abrTest();
    ($this->send)($test, $test)->assertExactJson(['results' => ['filed', 'already']]);
    ($this->send)($test)->assertExactJson(['results' => ['already']]);
    expect(DeviceTest::withoutGlobalScopes()->count())->toBe(1);
});

it('refuses a broken test without losing the good ones', function (array $broken) {
    ($this->send)($broken, abrTest())->assertOk()->assertExactJson(['results' => ['refused', 'filed']]);
})->with([
    'empty' => fn () => [],
    'type' => fn () => abrTest(['type' => 'assr']),
    'ear' => fn () => abrTest(['ear' => 'both']),
    'no data' => fn () => array_diff_key(abrTest(), ['abr' => 1]),
    'text among samples' => fn () => abrTest(['abr' => ['traces' => [['samples' => ['<b>']]]]]),
    'too many samples' => fn () => abrTest(['abr' => ['traces' => [['samples' => array_fill(0, 5000, 1)]]]]),
    'unknown wave' => fn () => abrTest(['abr' => ['traces' => [['marks' => [['wave' => 'IX']]]]]]),
    'unknown field' => fn () => abrTest(['abr' => ['extra' => 1]]),
    'one TEOAE wave' => fn () => tap(teoaeTest(), function (&$t) {
        unset($t['teoae']['waves'][1]);
    }),
]);

it('takes at most ten tests at a time', function () {
    ($this->send)(...array_map(fn () => abrTest(), range(1, 11)))->assertUnprocessable();
});

// ---- waiting list ----

it('shows waiting tests and files all tests of that person with one click', function () {
    ($this->send)(abrTest(['patient' => ['birth_date' => '1990-04-05']]), teoaeTest(['patient' => ['birth_date' => '1990-04-05']]), abrTest(['patient' => ['number' => '5', 'first_name' => 'Someone', 'last_name' => 'Else', 'birth_date' => '1950-01-01']]));
    $this->actingAs($this->adminOf($this->lab));

    $this->get(route('lab.dashboard'))->assertSee('aria-label="3 device tests waiting for a client"', false);
    $this->get(route('lab.device-tests'))->assertOk()->assertSee('05 Apr 1990')->assertSee('Name same')->assertSee('Birth date different')->assertSee('No similar client found');

    $first = DeviceTest::where('type', 'abr')->where('patient_number', '12345678')->sole();
    Volt::test('pages.lab.device-tests')->call('assign', $first->id, $this->client->id)->assertHasNoErrors()->assertDispatched('toast');

    expect(DeviceTest::where('patient_id', $this->client->id)->where('filed_by', 'user')->count())->toBe(2)
        ->and(DeviceTest::waiting()->count())->toBe(1)
        ->and(AudiologySession::count())->toBe(1);
});

it('finds another client by searching', function () {
    ($this->send)(abrTest(['patient' => ['number' => '1', 'first_name' => 'Typing', 'last_name' => 'Mistake']]));
    $this->actingAs($this->adminOf($this->lab));

    Volt::test('pages.lab.device-tests')->call('choose', DeviceTest::sole()->id)->set('search', 'person te')->assertSee('12345678')
        ->call('assign', DeviceTest::sole()->id, $this->client->id);
    expect(DeviceTest::sole()->patient_id)->toBe($this->client->id);
});

it('undoes a wrong choice and leaves no empty session behind', function () {
    ($this->send)(abrTest(), teoaeTest());
    $this->actingAs($this->adminOf($this->lab));
    [$a, $b] = DeviceTest::orderBy('id')->pluck('id');

    $page = Volt::test('pages.lab.device-tests')->call('show', 'filed')->assertSee('Saved automatically')->call('putBack', $a);
    expect(AudiologySession::count())->toBe(1)->and(DeviceTest::waiting()->count())->toBe(1);
    $page->call('putBack', $b);
    expect(AudiologySession::count())->toBe(0)->and(DeviceTest::waiting()->count())->toBe(2);
});

it('never deletes a session that was already there or has other content', function () {
    $session = ($this->asLab)(fn () => AudiologySession::create(['patient_id' => $this->client->id, 'session_datetime' => '2026-12-29 09:00']));
    ($this->send)(abrTest(), abrTest(['tested_at' => '2026-12-28T10:00:00']));
    $this->actingAs($this->adminOf($this->lab));
    AudiologySession::whereKeyNot($session->id)->sole()->update(['comments' => 'Seen by the doctor']);

    $page = Volt::test('pages.lab.device-tests');
    DeviceTest::pluck('id')->each(fn ($id) => $page->call('putBack', $id));
    expect(AudiologySession::count())->toBe(2);
});

it('removes tests that are not needed and can bring them back', function () {
    ($this->send)($test = abrTest(['patient' => ['number' => '9']]));
    $this->actingAs($this->adminOf($this->lab));
    $id = DeviceTest::sole()->id;

    $page = Volt::test('pages.lab.device-tests')->call('dismiss', $id);
    expect(DeviceTest::waiting()->count())->toBe(0);
    ($this->send)($test)->assertExactJson(['results' => ['already']]);

    $page->call('show', 'removed')->assertSee('Put back')->call('putBack', $id);
    expect(DeviceTest::waiting()->count())->toBe(1);
});

it('keeps labs, clients and guests apart', function () {
    ($this->send)(abrTest(['patient' => ['number' => '9']]));
    $id = DeviceTest::withoutGlobalScopes()->sole()->id;
    $other = $this->createLab(['code' => 'OTH']);
    $foreign = $this->createPatient($other);

    $this->get('/'.$this->lab->slug.'/device-tests')->assertRedirect();
    $this->actingAs($this->createCustomer($this->lab))->get(route('lab.device-tests'))->assertForbidden();
    $this->get(route('lab.helper'))->assertForbidden();

    $this->actingAs($this->adminOf($this->lab));
    expect(fn () => Volt::test('pages.lab.device-tests')->call('assign', $id, $foreign->id))->toThrow(ModelNotFoundException::class);

    $this->actingAs($this->adminOf($other));
    $this->get(route('lab.device-tests'))->assertOk()->assertDontSee('Test Person');
    Volt::test('pages.lab.device-tests')->call('assign', $id, $foreign->id)->assertStatus(409);
    expect(DeviceTest::withoutGlobalScopes()->sole()->patient_id)->toBeNull();
});

// ---- connected computers ----

it('never connects a computer to the public demo lab', function () {
    $this->lab->update(['is_demo' => true]);
    $this->actingAs($this->adminOf($this->lab));
    $this->get(route('lab.helper'))->assertOk()->assertSee('cannot be connected to the demo lab')->assertDontSee('Make connection code');
    Volt::test('pages.lab.helper-connections')->set('name', 'Room 2')->call('create')->assertForbidden();
});

it('makes no code over an unprotected connection', function () {
    $this->actingAs($this->adminOf($this->lab));
    $this->get('http://clinic.example.com/'.$this->lab->slug.'/settings/sentiero')->assertSee('no secure (https) connection')->assertDontSee('Make connection code');
});

it('makes a code that is shown once and can be withdrawn', function () {
    $this->actingAs($this->adminOf($this->lab));
    $this->get(route('lab.helper'))->assertOk()->assertSee('Clinic laptop')->assertDontSee('otc_');

    $page = Volt::test('pages.lab.helper-connections')->call('create')->assertHasErrors('name')
        ->set('name', 'Room 2')->call('create')->assertHasNoErrors()->assertSee('otc_');
    $code = $page->get('code');
    $page->call('done')->assertDontSee('otc_');

    app('auth')->forgetGuards();
    $this->withToken(Str::after($code, '#'))->getJson('/api/helper')->assertOk();

    $this->actingAs($this->adminOf($this->lab));
    Volt::test('pages.lab.helper-connections')->call('disconnect', HelperConnection::where('name', 'Room 2')->sole()->id);
    $this->withToken(Str::after($code, '#'))->getJson('/api/helper')->assertUnauthorized();
});
