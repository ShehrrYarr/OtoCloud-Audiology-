<?php

use App\Models\Patient;
use App\Models\Plan;
use App\Models\User;
use App\Support\ClinicClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
});

function fillClient($component, array $overrides = [])
{
    $values = [
        'first_name' => 'Safdar', 'last_name' => 'Ali', 'birth_date' => '2000-12-20', 'gender' => 'male',
        'mobile' => '0300 1234567', 'cnic' => '31202 1234567 8', 'email' => 'Safdar@Example.PK',
        ...$overrides,
    ];

    foreach ($values as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component;
}

it('suggests a DDMMYY + counter Person ID for a new client', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));

    Volt::test('pages.lab.clients')->assertSet('form.person_id', '20122601');
});

it('creates a client with every field and normalised identifiers', function () {
    Storage::fake('lab_files');

    $component = fillClient(Volt::test('pages.lab.clients'), [
        'initials' => 'SA', 'address' => 'Circular Road', 'category_1' => 'Adult', 'category_2' => 'Tinnitus', 'with_schedule_today' => true,
    ])->set('picture', UploadedFile::fake()->image('safdar.jpg'));

    $component->call('save')->assertHasNoErrors();

    $patient = Patient::sole();
    expect($patient->lab_id)->toBe($this->lab->id)
        ->and($patient->mobile)->toBe('+923001234567')
        ->and($patient->cnic)->toBe('3120212345678')
        ->and($patient->email)->toBe('safdar@example.pk')
        ->and($patient->address)->toBe('Circular Road')
        ->and($patient->category_2)->toBe('Tinnitus')
        ->and($patient->with_schedule_today)->toBeTrue()
        ->and($patient->picture_path)->not->toBeNull();

    Storage::disk('lab_files')->assertExists($patient->picture_path);
    $component->assertSet('selectedId', $patient->id)->assertSet('form.cnic', '31202-1234567-8');
    $this->assertDatabaseHas('audit_logs', ['action' => 'patient.created', 'subject_id' => $patient->id]);
});

it('requires the starred fields', function () {
    Volt::test('pages.lab.clients')
        ->set('form.person_id', '')
        ->call('save')
        ->assertHasErrors(['form.first_name', 'form.last_name', 'form.person_id', 'form.birth_date', 'form.gender']);
});

it('rejects malformed CNIC, mobile and future birth dates', function () {
    fillClient(Volt::test('pages.lab.clients'), ['cnic' => '1234', 'mobile' => '12345', 'birth_date' => ClinicClock::now()->addDay()->format('Y-m-d')])
        ->call('save')
        ->assertHasErrors(['form.cnic', 'form.mobile', 'form.birth_date']);
});

it('explains a birth date that is not a usable date', function (string $typed, string $message) {
    fillClient(Volt::test('pages.lab.clients'), ['birth_date' => $typed])
        ->call('save')
        ->assertHasErrors('form.birth_date')
        ->assertSee($message);

    expect(Patient::count())->toBe(0);
})->with([
    'not a real day' => ['31/02/2000', 'Enter a real date as day/month/year, e.g. 20/12/2000.'],
    'month and day swapped (never read as US order)' => ['05/13/2000', 'Enter a real date as day/month/year, e.g. 20/12/2000.'],
    'half typed' => ['20/12/', 'Enter a real date as day/month/year, e.g. 20/12/2000.'],
    'future' => [fn () => ClinicClock::now()->addDay()->format('Y-m-d'), "The birth date can't be in the future."],
    'before 1900' => ['1899-12-31', 'The birth date must be in 1900 or later.'],
]);

it('accepts a newborn, and the birth date is a typed field without a picker', function () {
    fillClient(Volt::test('pages.lab.clients'), ['birth_date' => now()->format('Y-m-d')])
        ->assertSeeHtml('x-data="birthDate(')
        ->assertSeeHtml('placeholder="dd/mm/yyyy"')
        ->assertDontSee('Pick the birth date')
        ->call('save')
        ->assertHasNoErrors();

    expect(Patient::sole()->birth_date->isToday())->toBeTrue();
});

it('keeps Person IDs unique within a lab but not across labs', function () {
    $this->createPatient($this->lab, ['person_id' => '20122601']);
    $other = $this->createLab(['code' => 'LHC']);
    $this->createPatient($other, ['person_id' => '20122699']);

    fillClient(Volt::test('pages.lab.clients'), ['person_id' => '20122601'])->call('save')->assertHasErrors('form.person_id');
    fillClient(Volt::test('pages.lab.clients'), ['person_id' => '20122699'])->call('save')->assertHasNoErrors();
});

it('loads, edits and deletes a selected client', function () {
    $patient = $this->createPatient($this->lab, ['first_name' => 'Aswad', 'last_name' => 'Fatima']);

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])
        ->assertSet('form.first_name', 'Aswad')
        ->set('form.address', 'Railway Road')
        ->call('save')
        ->assertHasNoErrors();

    expect($patient->fresh()->address)->toBe('Railway Road');

    Volt::test('pages.lab.clients')->call('select', $patient->id)->call('delete');

    expect(Patient::count())->toBe(0);
});

it('searches by name, Person ID or a mobile typed with dashes', function () {
    $this->createPatient($this->lab, ['first_name' => 'Aswad', 'last_name' => 'Fatima', 'person_id' => '04121701', 'mobile' => '0300-1234501']);
    $this->createPatient($this->lab, ['first_name' => 'Fazal', 'last_name' => 'Kareem', 'person_id' => '14021802', 'mobile' => '0301-2345602']);

    Volt::test('pages.lab.clients')->set('search', 'aswad fatima')->assertSee('04121701')->assertDontSee('14021802');
    Volt::test('pages.lab.clients')->set('search', '1402')->assertSee('Kareem')->assertDontSee('Fatima');
    Volt::test('pages.lab.clients')->set('search', '0301-234')->assertSee('Kareem')->assertDontSee('Fatima');
});

it('never shows or opens another lab\'s clients', function () {
    $other = $this->createLab(['code' => 'LHC']);
    $foreign = $this->createPatient($other, ['first_name' => 'Foreign']);

    Volt::test('pages.lab.clients')->assertDontSee('Foreign');
    Volt::test('pages.lab.clients', ['selectedId' => $foreign->id])->assertSet('selectedId', null);

    expect(fn () => Volt::test('pages.lab.clients')->call('select', $foreign->id))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('sets, resets and removes customer portal credentials', function () {
    $patient = $this->createPatient($this->lab, ['email' => 'aswad@example.pk', 'mobile' => '0300-1234501', 'cnic' => '31202-1234501-2']);

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])
        ->call('openPortal')
        ->set('portalPassword', 'Portal#2026')
        ->call('savePortalPassword')
        ->assertHasNoErrors();

    $user = $patient->fresh()->user;
    expect($user->role->value)->toBe('customer')
        ->and($user->cnic)->toBe('3120212345012')
        ->and(Hash::check('Portal#2026', $user->password))->toBeTrue();

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])->call('revokePortal');

    expect($patient->fresh()->user_id)->toBeNull()->and(User::find($user->id))->toBeNull();
});

it('keeps the portal login in step when the client\'s mobile changes', function () {
    $patient = $this->createPatient($this->lab, ['mobile' => '0300-1234501']);
    app(App\Services\PortalAccountManager::class)->setCredentials($patient, 'Portal#2026');

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])->set('form.mobile', '0333-7654321')->call('save')->assertHasNoErrors();

    expect($patient->fresh()->user->phone)->toBe('+923337654321');
});

it('refuses a portal login without any identifier', function () {
    $patient = $this->createPatient($this->lab, ['email' => null, 'mobile' => null, 'cnic' => null]);

    Volt::test('pages.lab.clients', ['selectedId' => $patient->id])
        ->set('portalPassword', 'Portal#2026')->call('savePortalPassword')->assertHasErrors('portalPassword');
});

it('enforces the plan\'s client limit', function () {
    $this->lab->update(['plan_id' => Plan::create(['name' => 'Tiny', 'slug' => 'tiny', 'max_patients' => 1])->id]);
    $this->createPatient($this->lab);

    fillClient(Volt::test('pages.lab.clients'))->call('save')->assertHasErrors('form.first_name');
});

it('no longer asks for phone, fax or the detailed address, and keeps what older clients had', function () {
    $old = [
        'phone' => '+92622881234', 'fax' => '+92622881235', 'address2' => 'Block B', 'zipcode' => '63100',
        'city' => 'Bahawalpur', 'country' => 'Pakistan', 'state' => 'Punjab', 'county' => 'Saddar',
    ];
    $patient = $this->createPatient($this->lab, ['first_name' => 'Aswad', ...$old]);

    $clients = Volt::test('pages.lab.clients', ['selectedId' => $patient->id]);
    foreach (array_keys($old) as $field) {
        $clients->assertDontSeeHtml('id="'.$field.'"')->assertDontSeeHtml("sortBy('{$field}')");
    }
    $clients->assertSeeHtml('id="address"')->assertSeeHtml('id="mobile"')->assertDontSee('Bahawalpur');

    // Saving the shorter form leaves the older details alone.
    $clients->set('form.first_name', 'Aswa')->call('save')->assertHasNoErrors();
    expect($patient->fresh()->only(array_keys($old)))->toBe($old)
        ->and($patient->fresh()->first_name)->toBe('Aswa');

    // Hidden details don't produce unexplained search matches.
    Volt::test('pages.lab.clients')->set('search', 'Bahawalpur')->assertSee('No clients match your search.')
        ->call('sortBy', 'city')->assertStatus(400);
});
