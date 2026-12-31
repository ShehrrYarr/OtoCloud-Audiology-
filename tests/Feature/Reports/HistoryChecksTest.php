<?php

/* Yes / No checks for "History and complaint": defaults, Lab settings › History checks, Report tab. */

use App\Actions\Labs\ProvisionLab;
use App\Models\AudiologySession;
use App\Models\AuditLog;
use App\Models\Lab;
use App\Reports\HistoryChecks;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
    $this->labels = fn (?Lab $lab = null) => collect(HistoryChecks::forLab(($lab ?? $this->lab)->fresh()))->mapWithKeys(fn ($g) => [$g['name'] => array_column($g['checks'], 'label')])->all();
    $this->report = function () {
        $patient = $this->createPatient($this->lab);

        return AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => now()]);
    };
});

it('gives every new lab its own copy of the default checks', function () {
    $lab = app(ProvisionLab::class)->handle(['name' => 'New Lab', 'code' => 'NEW'], ['name' => 'Admin', 'email' => 'new@example.test', 'password' => 'A-long-password-1']);

    expect($lab->fresh()->setting(HistoryChecks::SETTING))->toBe(HistoryChecks::defaults())
        ->and(collect(HistoryChecks::defaults())->pluck('checks')->flatten(1))->toHaveCount(33);
});

it('gives existing labs the default checks once, and keeps their other settings', function () {
    [$own, $empty] = [$this->createLab(['code' => 'OWN']), $this->createLab(['code' => 'EMP'])];
    $own->update(['settings_json' => [HistoryChecks::SETTING => []]]);
    $empty->update(['settings_json' => null]);
    $this->lab->update(['settings_json' => ['reports' => ['ink' => 'mono']]]);
    // Until then a lab without its own list is offered the defaults as well.
    expect(HistoryChecks::forLab($empty->fresh()))->toBe(HistoryChecks::defaults())->and(HistoryChecks::forLab($own->fresh()))->toBe([]);

    $migration = require database_path('migrations/2026_12_31_000100_add_history_checks_to_labs.php');
    $migration->up();

    expect($this->lab->fresh()->setting('reports.ink'))->toBe('mono')
        ->and($this->lab->fresh()->setting(HistoryChecks::SETTING))->toBe(HistoryChecks::defaults())
        ->and($empty->fresh()->setting(HistoryChecks::SETTING))->toBe(HistoryChecks::defaults())
        ->and($own->fresh()->setting(HistoryChecks::SETTING))->toBe([]);

    $migration->down();
    expect($this->lab->fresh()->settings_json)->toBe(['reports' => ['ink' => 'mono']])
        ->and(DB::table('labs')->where('id', $empty->id)->value('settings_json'))->toBeNull();
});

it('has complete default checks', function () {
    $checks = collect(HistoryChecks::defaults())->pluck('checks')->flatten(1);
    expect($checks->pluck('id')->unique())->toHaveCount($checks->count());
    foreach ($checks as $check) {
        expect($check['yes'])->toEndWith('.')->and($check['no'])->toEndWith('.')
            ->and(str_contains($check['yes'], '[ear]'))->toBe($check['ear']);
    }
    $byId = $checks->keyBy('id');
    expect($byId['nicu']['yes'])->toBe('H/O NICU stay.')
        ->and($byId['discharge']['yes'])->toBe('H/O [ear] ear discharge.')
        ->and($byId['discharge']['no'])->toBe('No H/O ear discharge.')
        ->and($byId['aid_benefit']['all_no'])->toBeFalse()
        ->and($byId['decreased_hearing'])->toMatchArray(['ear' => true, 'time' => true, 'choices' => [['since few years']]])
        ->and($byId['tinnitus']['choices'])->toBe([['at times', 'continuous'], ['pulsatile', 'non pulsatile']])
        ->and($byId['vertigo']['choices'])->toBe([['lasting for few seconds', 'lasting for few seconds to minutes', 'lasting for hours']])
        ->and($byId['arousal'])->toMatchArray(['yes' => 'H/O arousal on making loud sounds.', 'no' => 'No H/O arousal on making loud sounds.', 'all_no' => false]);
});

it('adds, changes, hides, moves and deletes checks in Lab settings', function () {
    $this->get(route('lab.history-checks', ['lab' => $this->lab->slug]))->assertOk()->assertSee('Ear discharge')->assertSee('No H/O ear discharge.');
    $page = Volt::test('pages.lab.history-checks');

    $page->call('create', 'ear')->set('label', '  Ear   trauma ')->set('ear', true)->call('save')->assertHasNoErrors();
    $added = collect(HistoryChecks::forLab($this->lab->fresh()))->firstWhere('id', 'ear')['checks'][6];
    expect($added)->toMatchArray(['label' => 'Ear trauma', 'yes' => 'H/O [ear] ear trauma.', 'no' => 'No H/O ear trauma.', 'ear' => true, 'hidden' => false]);

    // Changed without the ear and moved to another group; its number stays, so old answers still match.
    $page->call('edit', $added['id'])->assertSet('label', 'Ear trauma')->set('group', 'medical')->set('ear', false)->call('save')->assertHasNoErrors();
    $moved = collect(HistoryChecks::forLab($this->lab->fresh()))->firstWhere('id', 'medical')['checks'];
    expect(end($moved))->toMatchArray(['id' => $added['id'], 'yes' => 'H/O ear trauma.']);

    $page->call('move', $added['id'], -1);
    expect(($this->labels)()['Medical history'])->toBe(['Diabetes', 'Hypertension', 'Head injury', 'Ototoxic medicines', 'Meningitis', 'Flu or nasal allergy', 'Ear trauma', 'Facial weakness']);
    $page->call('move', 'diabetes', -1); // first already
    expect(($this->labels)()['Medical history'][0])->toBe('Diabetes');

    $page->call('toggleHidden', 'diabetes')->assertSee('Hidden');
    expect(collect(HistoryChecks::offered($this->lab->fresh()))->pluck('checks')->flatten(1)->pluck('id'))->not->toContain('diabetes');
    $page->call('delete', $added['id']);
    expect(($this->labels)()['Medical history'])->not->toContain('Ear trauma')
        ->and(AuditLog::where('action', 'lab.history_checks')->count())->toBeGreaterThan(4);
});

it('refuses doubles, empty names and an ear without a place', function () {
    $page = Volt::test('pages.lab.history-checks')->call('create', 'ear')->call('save')->assertHasErrors('label');
    $page->set('label', 'tinnitus')->call('save')->assertHasErrors('label');
    $page->set('label', 'Pain')->set('ear', true)->set('yes', 'Pain since the accident')->call('save')->assertHasErrors('yes');
    $page->set('yes', 'Pain in [ear] ear')->call('save')->assertHasNoErrors();
    expect(collect(HistoryChecks::forLab($this->lab->fresh()))->pluck('checks')->flatten(1)->firstWhere('label', 'Pain')['yes'])->toBe('Pain in [ear] ear.');
});

it('takes the choices as lines with slashes and shows them the same way again', function () {
    $page = Volt::test('pages.lab.history-checks')->call('create', 'balance')->set('label', 'Falls')
        ->set('choices', " Rarely /often/ /Often \n\nIndoors / outdoors ")->call('save')->assertHasNoErrors()->assertSee('Choices: rarely · often · indoors · outdoors');
    $falls = collect(HistoryChecks::forLab($this->lab->fresh()))->pluck('checks')->flatten(1)->firstWhere('label', 'Falls');
    expect($falls['choices'])->toBe([['rarely', 'often'], ['indoors', 'outdoors']]);

    $page->call('edit', $falls['id'])->assertSet('choices', "rarely / often\nindoors / outdoors")->call('save')->assertHasNoErrors();
    foreach (["a / b\nb / c", implode('/', range(1, 11)), implode("\n", range(1, 7)), str_repeat('x', 61)] as $wrong) {
        $page->call('edit', $falls['id'])->set('choices', $wrong)->call('save')->assertHasErrors('choices');
    }
    expect(collect(HistoryChecks::forLab($this->lab->fresh()))->pluck('checks')->flatten(1)->firstWhere('label', 'Falls'))->toBe($falls);
});

it('manages groups and brings the defaults back', function () {
    $page = Volt::test('pages.lab.history-checks')
        ->call('createGroup')->set('groupName', 'hearing')->call('saveGroup')->assertHasErrors('groupName')
        ->set('groupName', 'Work')->call('saveGroup')->assertHasNoErrors();
    $id = collect(HistoryChecks::forLab($this->lab->fresh()))->firstWhere('name', 'Work')['id'];
    $page->call('moveGroup', $id, -1)->call('editGroup', $id)->set('groupName', 'Job')->call('saveGroup')->call('deleteGroup', 'children');
    expect(array_keys(($this->labels)()))->toBe(['Hearing', 'Ear', 'Balance', 'Medical history', 'Job', 'Hearing aids']);
    $page->call('useDefaults');
    expect(HistoryChecks::forLab($this->lab->fresh()))->toBe(HistoryChecks::defaults());
});

it('keeps other settings, and Lab settings keeps the checks', function () {
    Volt::test('pages.lab.history-checks')->call('toggleHidden', 'tinnitus');
    Volt::test('pages.lab.settings')->set('signatory_name', 'Invented Name')->call('save')->assertHasNoErrors();
    Volt::test('pages.lab.history-checks')->call('delete', 'earache');
    $lab = $this->lab->fresh();
    expect($lab->setting('reports.signatory_name'))->toBe('Invented Name')
        ->and(($this->labels)()['Ear'])->not->toContain('Earache')
        ->and(collect(HistoryChecks::forLab($lab))->pluck('checks')->flatten(1)->firstWhere('id', 'tinnitus')['hidden'])->toBeTrue();
});

it('never shows or changes the checks of another lab', function () {
    $other = $this->createLab(['code' => 'TWO']);
    Volt::test('pages.lab.history-checks')->call('delete', 'tinnitus');
    expect(($this->labels)($other)['Hearing'])->toContain('Tinnitus')->and(($this->labels)()['Hearing'])->not->toContain('Tinnitus');
});

it('saves the answers together with the history', function () {
    $session = ($this->report)();
    $text = 'No H/O earache. H/O B/L tinnitus at times. Typed by hand.';
    $answers = [
        'earache' => ['answer' => 'no', 'ear' => null, 'choices' => [], 'time' => '', 'text' => 'No H/O earache.'],
        'tinnitus' => ['answer' => 'yes', 'ear' => 'both', 'choices' => ['at times'], 'time' => '', 'text' => 'H/O B/L tinnitus at times.'],
        'diabetes' => ['answer' => 'no', 'ear' => null, 'time' => '', 'text' => 'No H/O diabetes.'], // no longer in the box
        'bad id!' => ['answer' => 'no', 'text' => 'Typed by hand.'],
        'wrong' => 'x',
    ];
    $form = Volt::test('suite.report', ['session' => $session])->assertSee('All others No')->assertSee('Ear discharge')->call('saveLine', 'history', $text, $answers);

    $saved = $session->fresh()->report_json;
    expect($saved['text']['history']['text'])->toBe($text)
        ->and($saved['history_checks'])->toBe(['earache' => $answers['earache'], 'tinnitus' => $answers['tinnitus']]);

    // Another box leaves them alone; an answer whose sentence is changed by hand goes.
    $form->call('saveLine', 'plan', 'Hearing aids');
    expect($session->fresh()->report_json['history_checks'])->toHaveCount(2);
    $form->call('saveLine', 'history', 'No H/O earache. Typed by hand.', $answers);
    expect(array_keys($session->fresh()->report_json['history_checks']))->toBe(['earache']);

    $form->call('saveLine', 'plan', '')->call('saveLine', 'history', '', []);
    expect($session->fresh()->report_json['history_checks'] ?? null)->toBeNull();
});

it('shows only what the lab offers on the report page', function () {
    $session = ($this->report)();
    Volt::test('pages.lab.history-checks')->call('toggleHidden', 'earache');
    Volt::test('suite.report', ['session' => $session])->assertSee('Ear discharge')->assertDontSee('No H/O earache.');

    HistoryChecks::save($this->lab->fresh(), []);
    Volt::test('suite.report', ['session' => $session->fresh()])->assertDontSee('All others No')->assertSee('History and complaint');
});

it('writes, changes and removes sentences correctly', function () {
    $node = Process::run('node --version');
    if ($node->failed()) {
        $this->markTestSkipped('Node is not installed.');
    }
    $result = Process::path(base_path())->run('node --test tests/js/history-text.test.mjs');
    expect($result->successful())->toBeTrue($result->output());
});
