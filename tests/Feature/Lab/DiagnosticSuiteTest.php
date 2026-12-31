<?php

use App\Models\AcousticReflex;
use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\TympanometryRecord;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab, ['first_name' => 'Aswad', 'last_name' => 'Fatima']);
});

function newSession($patient): AudiologySession
{
    return AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => now(), 'examiner_name' => 'ADM']);
}

function airPoint(array $overrides = []): array
{
    return [
        'ear' => 'right', 'conduction' => 'air', 'transducer' => 'phone', 'stimulus' => 'tone', 'masked' => false,
        'masking_level_db' => null, 'curve_type' => 'HL', 'frequency_hz' => 1000, 'db_hl' => 35, 'no_response' => false,
        ...$overrides,
    ];
}

it('opens the suite with an empty state and starts a session on request', function () {
    $this->get(route('lab.suite', ['patient' => $this->patient, 'test' => 'aud']))
        ->assertOk()->assertSee('No sessions for Aswad yet');

    $component = Volt::test('pages.lab.suite', ['patient' => $this->patient, 'test' => 'aud'])->call('newSession');

    $session = AudiologySession::sole();
    expect($session->lab_id)->toBe($this->lab->id)->and($session->examiner_name)->not->toBeEmpty();
    $component->assertSet('sessionId', $session->id);
});

it('autosaves session details', function () {
    $session = newSession($this->patient);

    Volt::test('pages.lab.suite', ['patient' => $this->patient, 'test' => 'aud'])
        ->set('examiner_name', 'HT')
        ->set('diagnosis', 'Mild conductive loss')
        ->set('status', 'final')
        ->assertHasNoErrors();

    expect($session->fresh())
        ->examiner_name->toBe('HT')
        ->diagnosis->toBe('Mild conductive loss')
        ->status->value->toBe('final');
});

it('refuses another lab\'s client in the suite', function () {
    $foreign = $this->createPatient($this->createLab(['code' => 'LHC']));

    $this->get(route('lab.suite', ['patient' => $foreign->id, 'test' => 'aud']))->assertNotFound();
});

it('stores a threshold from the audiometer and updates it in place', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint())->assertHasNoErrors();
    $aud->call('storePoint', airPoint(['db_hl' => 40]));

    expect(AudiogramPoint::sole())
        ->db_hl->toBe(40)
        ->lab_id->toBe($this->lab->id)
        ->transducer->value->toBe('phone');
});

it('steps by octave but still stores half-octaves clicked on the chart', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->assertSee('Next octave (→)')->assertSee('Previous octave (←)')
        ->assertSee('click the chart for half-octaves')
        // ↓ moves the cursor down the chart (louder), like the audiogram's axis.
        ->assertSee('title="Louder, +5 dB (↓)"', false)->assertSee('title="Softer, −5 dB (↑)"', false);

    foreach ([750, 1500, 3000, 6000] as $hz) {
        $aud->call('storePoint', airPoint(['frequency_hz' => $hz]))->assertHasNoErrors();
    }
    expect(AudiogramPoint::pluck('frequency_hz')->sort()->values()->all())->toBe([750, 1500, 3000, 6000]);
});

it('deletes the point at the cursor with Del whether masking is on or off, masked first', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);
    $aud->call('storePoint', airPoint(['frequency_hz' => 2000, 'masked' => true, 'masking_level_db' => 50, 'db_hl' => 55]));

    // A masked point is deleted even though Del carries no masking state.
    $aud->call('deletePointAt', 'right', 'air', 2000)->assertNotDispatched('toast');
    expect(AudiogramPoint::count())->toBe(0);

    // Old sessions can hold both: the masked one goes first, then the unmasked one.
    $base = ['audiology_session_id' => $session->id, 'lab_id' => $this->lab->id];
    AudiogramPoint::create([...airPoint(['db_hl' => 30]), ...$base]);
    AudiogramPoint::create([...airPoint(['db_hl' => 45, 'masked' => true, 'masking_level_db' => 50]), ...$base]);
    AudiogramPoint::create([...airPoint(['conduction' => 'bone', 'transducer' => 'bone', 'db_hl' => 20]), ...$base]);
    AudiogramPoint::create([...airPoint(['curve_type' => 'MCL', 'db_hl' => 60]), ...$base]);

    $aud->call('deletePointAt', 'right', 'air', 1000);
    expect(AudiogramPoint::where('conduction', 'air')->where('curve_type', 'HL')->pluck('db_hl')->all())->toBe([30]);
    $aud->call('deletePointAt', 'right', 'air', 1000);
    expect(AudiogramPoint::where('conduction', 'air')->where('curve_type', 'HL')->count())->toBe(0)
        ->and(AudiogramPoint::count())->toBe(2); // bone and MCL untouched

    $aud->call('deletePointAt', 'right', 'air', 1000)
        ->assertDispatched('toast', message: 'No point at Right AC 1 kHz.');
    $aud->call('deletePointAt', 'ff1', 'free_field', 1500)
        ->assertDispatched('toast', message: 'No point at FF1 1.5 kHz.');
    $aud->call('deletePointAt', 'middle', 'air', 1000)->assertStatus(400);
});

it('replaces the unmasked threshold when a masked one is stored, and records the masking level', function (array $spot) {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint([...$spot, 'db_hl' => 35]));
    $aud->call('storePoint', airPoint([...$spot, 'masked' => true, 'masking_level_db' => 60, 'db_hl' => 50]))
        ->assertReturned(true)
        ->assertDispatched('toast', fn ($event, $params) => str_starts_with($params['message'], 'Replaced unmasked 35 dB')
            && $params['action']['label'] === 'Undo' && $params['action']['event'] === 'aud-undo-step');

    expect(AudiogramPoint::sole())
        ->masked->toBeTrue()
        ->db_hl->toBe(50)
        ->masking_level_db->toBe(60);
})->with([
    'air' => [['conduction' => 'air']],
    'bone' => [['conduction' => 'bone', 'transducer' => 'bone']],
    'free field' => [['ear' => 'ff1', 'conduction' => 'free_field', 'transducer' => 'free_field', 'stimulus' => 'warble']],
]);

it('only replaces the unmasked point at the same ear, conduction, curve and frequency', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint())                                                     // right AC 1 kHz: replaced
        ->call('storePoint', airPoint(['frequency_hz' => 2000]))                             // other frequency
        ->call('storePoint', airPoint(['ear' => 'left']))                                    // other ear
        ->call('storePoint', airPoint(['conduction' => 'bone', 'transducer' => 'bone']))     // other conduction
        ->call('storePoint', airPoint(['curve_type' => 'UCL', 'db_hl' => 100]))              // other curve
        ->call('storePoint', airPoint(['masked' => true, 'masking_level_db' => 55, 'db_hl' => 45]));

    expect(AudiogramPoint::count())->toBe(5)
        ->and(AudiogramPoint::where(['ear' => 'right', 'conduction' => 'air', 'curve_type' => 'HL', 'frequency_hz' => 1000])->pluck('masked')->all())->toBe([true]);
});

it('keeps the masked threshold when an unmasked value is entered on top of it', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint(['masked' => true, 'masking_level_db' => 60, 'db_hl' => 50]));
    $aud->call('storePoint', airPoint(['db_hl' => 30]))
        ->assertReturned(false)
        ->assertDispatched('toast', fn ($event, $params) => $params['type'] === 'warning'
            && $params['message'] === 'Right AC, 1 kHz already has a masked threshold (50 dB). Delete it first to enter an unmasked value.');

    expect(AudiogramPoint::sole())->masked->toBeTrue()->db_hl->toBe(50);
});

/** Id of the newest undo step. */
function lastStepId($aud): string
{
    return collect($aud->get('undoStack'))->last()['id'];
}

it('undoes a replacement from its note: the masked point goes, the unmasked one comes back, once', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint(['db_hl' => 35, 'no_response' => true]))
        ->call('storePoint', airPoint(['masked' => true, 'masking_level_db' => 60, 'db_hl' => 50]));
    $id = lastStepId($aud);

    $aud->dispatch('aud-undo-step', id: $id)
        ->assertDispatched('toast', message: 'Undone: store masked Right AC 1 kHz 50 dB.');

    expect(AudiogramPoint::sole())->masked->toBeFalse()->db_hl->toBe(35)->no_response->toBeTrue()->lab_id->toBe($this->lab->id);

    $aud->dispatch('aud-undo-step', id: $id)->dispatch('aud-undo-step', id: 'made-up');
    expect(AudiogramPoint::sole())->db_hl->toBe(35);
});

it('does not undo over values entered since', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint(['db_hl' => 35]))
        ->call('storePoint', airPoint(['masked' => true, 'masking_level_db' => 60, 'db_hl' => 50]));
    $id = lastStepId($aud);
    $aud->call('deletePoint', 'right', 'air', 'HL', true, 1000)
        ->call('storePoint', airPoint(['db_hl' => 40]))
        ->dispatch('aud-undo-step', id: $id)
        ->assertDispatched('toast', fn ($event, $params) => $params['type'] === 'warning'
            && $params['message'] === 'Nothing undone for store masked Right AC 1 kHz 50 dB: it was all changed since.');

    expect(AudiogramPoint::sole())->db_hl->toBe(40);
});

it('applies the masking rule to the quick-entry table', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('setCell', 'left_bone', 500, '20')
        ->call('setCell', 'left_bone_m', 500, '35')
        ->assertHasNoErrors();
    expect(AudiogramPoint::sole())->masked->toBeTrue()->db_hl->toBe(35);

    $aud->call('setCell', 'left_bone', 500, '15')->assertHasErrors('cell.left_bone.500');
    expect(AudiogramPoint::sole())->masked->toBeTrue();
});

/** Right and left HL air + bone (one masked each), plus an MCL air point and an FF1 point. */
function seedCurves($aud): void
{
    foreach (['right', 'left'] as $ear) {
        foreach ([500 => 30, 1000 => 35, 2000 => 40] as $f => $db) {
            $aud->call('storePoint', airPoint(['ear' => $ear, 'frequency_hz' => $f, 'db_hl' => $db]));
            $aud->call('storePoint', airPoint(['ear' => $ear, 'conduction' => 'bone', 'transducer' => 'bone', 'frequency_hz' => $f, 'db_hl' => $db - 20]));
        }
        $aud->call('storePoint', airPoint(['ear' => $ear, 'masked' => true, 'masking_level_db' => 60, 'frequency_hz' => 4000, 'db_hl' => 55]));
        $aud->call('storePoint', airPoint(['ear' => $ear, 'conduction' => 'bone', 'transducer' => 'bone', 'masked' => true, 'masking_level_db' => 50, 'frequency_hz' => 4000, 'db_hl' => 45]));
    }
    $aud->call('storePoint', airPoint(['curve_type' => 'MCL', 'db_hl' => 70]));
    $aud->call('storePoint', airPoint(['ear' => 'ff1', 'conduction' => 'free_field', 'transducer' => 'free_field', 'stimulus' => 'warble', 'db_hl' => 25]));
}

it('deletes one ear\'s whole AC curve, masked and unmasked, in the selected curve type only', function () {
    $aud = Volt::test('suite.audiometry', ['session' => newSession($this->patient)]);
    seedCurves($aud);
    expect(AudiogramPoint::count())->toBe(18);

    $aud->assertSee('Delete AC')->assertSee('Delete BC')
        ->call('deleteConduction', 'air', 'right')
        ->assertDispatched('toast', fn ($event, $params) => $params['message'] === 'Deleted Right AC (4 points).' && $params['action']['label'] === 'Undo');

    expect(AudiogramPoint::where(['ear' => 'right', 'conduction' => 'air', 'curve_type' => 'HL'])->count())->toBe(0)
        ->and(AudiogramPoint::where(['ear' => 'right', 'conduction' => 'air', 'curve_type' => 'MCL'])->count())->toBe(1)
        ->and(AudiogramPoint::where(['ear' => 'left', 'conduction' => 'air'])->count())->toBe(4)
        ->and(AudiogramPoint::where('conduction', 'bone')->count())->toBe(8)
        ->and(AudiogramPoint::where('ear', 'ff1')->count())->toBe(1);
});

it('deletes the BC curve of both ears, and MCL only when MCL is selected', function () {
    $aud = Volt::test('suite.audiometry', ['session' => newSession($this->patient)]);
    seedCurves($aud);

    $aud->call('deleteConduction', 'bone', 'both')
        ->assertDispatched('toast', fn ($event, $params) => $params['message'] === 'Deleted Both ears BC (8 points).');
    expect(AudiogramPoint::where('conduction', 'bone')->count())->toBe(0)->and(AudiogramPoint::count())->toBe(10);

    $aud->set('curve', 'MCL')->call('deleteConduction', 'air', 'right')
        ->assertDispatched('toast', fn ($event, $params) => $params['message'] === 'Deleted Right AC (MCL) (1 point).');
    expect(AudiogramPoint::where('curve_type', 'MCL')->count())->toBe(0)->and(AudiogramPoint::count())->toBe(9);
});

it('says when there is nothing to delete and shows point counts in the menu', function () {
    $aud = Volt::test('suite.audiometry', ['session' => newSession($this->patient)]);
    $aud->call('storePoint', airPoint(['ear' => 'left']));

    expect($aud->instance()->curveCount('air', 'left'))->toBe(1)
        ->and($aud->instance()->curveCount('air', 'both'))->toBe(1)
        ->and($aud->instance()->curveCount('bone', 'left'))->toBe(0);

    $aud->call('deleteConduction', 'air', 'right')
        ->assertDispatched('toast', fn ($event, $params) => $params['message'] === 'No Right AC points to delete.' && ! isset($params['action']));
    expect(AudiogramPoint::count())->toBe(1);
});

it('undoes a curve delete once, keeping points entered since and the masking rule', function () {
    $aud = Volt::test('suite.audiometry', ['session' => newSession($this->patient)]);
    seedCurves($aud);
    $before = AudiogramPoint::where(['ear' => 'right', 'conduction' => 'air', 'curve_type' => 'HL'])->orderBy('frequency_hz')->get(['frequency_hz', 'db_hl', 'masked', 'masking_level_db'])->toArray();

    $aud->call('deleteConduction', 'air', 'right');
    $id = lastStepId($aud);
    $aud->dispatch('aud-undo-step', id: $id)
        ->assertDispatched('toast', message: 'Undone: delete Right AC (4 points).');

    expect(AudiogramPoint::where(['ear' => 'right', 'conduction' => 'air', 'curve_type' => 'HL'])->orderBy('frequency_hz')->get(['frequency_hz', 'db_hl', 'masked', 'masking_level_db'])->toArray())->toBe($before)
        ->and(AudiogramPoint::where('ear', 'right')->pluck('lab_id')->unique()->all())->toBe([$this->lab->id]);

    $aud->dispatch('aud-undo-step', id: $id)->dispatch('aud-undo-step', id: 'made-up');
    expect(AudiogramPoint::count())->toBe(18);

    // Delete again, re-enter 1 kHz unmasked and mask 500 Hz, then undo: those spots keep the new values.
    $aud->call('deleteConduction', 'air', 'right');
    $id = lastStepId($aud);
    $aud->call('storePoint', airPoint(['frequency_hz' => 1000, 'db_hl' => 60]))
        ->call('storePoint', airPoint(['frequency_hz' => 500, 'masked' => true, 'masking_level_db' => 55, 'db_hl' => 45]))
        ->dispatch('aud-undo-step', id: $id)
        ->assertDispatched('toast', fn ($event, $params) => $params['type'] === 'warning'
            && $params['message'] === 'Undone in part: delete Right AC (4 points). 2 of 4 changed since and were kept.');

    $right = AudiogramPoint::where(['ear' => 'right', 'conduction' => 'air', 'curve_type' => 'HL'])->get();
    expect($right)->toHaveCount(4)
        ->and($right->firstWhere('frequency_hz', 1000)->db_hl)->toBe(60)
        ->and($right->where('frequency_hz', 500)->sole())->masked->toBeTrue()->db_hl->toBe(45);
});

it('rejects other conductions and ears, and keeps deleted curves out of the browser\'s hands', function () {
    $session = newSession($this->patient);
    Volt::test('suite.audiometry', ['session' => $session])->call('deleteConduction', 'free_field', 'right')->assertStatus(400);
    Volt::test('suite.audiometry', ['session' => $session])->call('deleteConduction', 'air', 'ff1')->assertStatus(400);

    expect(fn () => Volt::test('suite.audiometry', ['session' => $session])
        ->set('redoStack', [['id' => 'x', 'label' => 'x', 'points' => [], 'display' => []]]))
        ->toThrow(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
});

it('keeps the undo list out of the browser\'s hands', function () {
    $session = newSession($this->patient);

    expect(fn () => Volt::test('suite.audiometry', ['session' => $session])
        ->set('undoStack', [['id' => 'forged', 'label' => 'x', 'points' => ['right|air|HL|1000|0' => [airPoint(), null]], 'display' => []]]))
        ->toThrow(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
});

function bonePoint(array $overrides = []): array
{
    return airPoint(['conduction' => 'bone', 'transducer' => 'bone', ...$overrides]);
}

it('copies unmasked BC to empty frequencies of the other ear, with Undo', function () {
    $session = newSession($this->patient);
    $base = ['audiology_session_id' => $session->id, 'lab_id' => $this->lab->id];
    foreach ([500 => 20, 1000 => 25, 2000 => 30, 4000 => 35] as $hz => $db) {
        AudiogramPoint::create([...bonePoint(['frequency_hz' => $hz, 'db_hl' => $db]), ...$base]);
    }
    AudiogramPoint::create([...bonePoint(['frequency_hz' => 250, 'db_hl' => 40, 'masked' => true, 'masking_level_db' => 50]), ...$base]); // masked: stays
    AudiogramPoint::create([...bonePoint(['frequency_hz' => 3000, 'db_hl' => 70, 'no_response' => true]), ...$base]);                // no response: skipped
    AudiogramPoint::create([...bonePoint(['ear' => 'left', 'frequency_hz' => 2000, 'db_hl' => 45]), ...$base]);                      // already there
    AudiogramPoint::create([...bonePoint(['curve_type' => 'MCL', 'frequency_hz' => 1500, 'db_hl' => 60]), ...$base]);               // other curve type

    $aud = Volt::test('suite.audiometry', ['session' => $session]);
    expect($aud->instance()->copyBoneCount('right'))->toBe(3)->and($aud->instance()->copyBoneCount('left'))->toBe(0);
    $aud->assertSee('Copy BC')->assertSee('Right → Left');

    $aud->call('copyBone', 'right')
        ->assertDispatched('toast', message: 'Copied Right BC to Left (3 points; 1 skipped, already there).');
    $leftBone = fn () => AudiogramPoint::where('ear', 'left')->where('conduction', 'bone')->where('curve_type', 'HL')
        ->orderBy('frequency_hz')->get(['frequency_hz', 'db_hl', 'masked'])->map(fn ($p) => [$p->frequency_hz, $p->db_hl, $p->masked])->all();
    expect($leftBone())->toBe([[500, 20, false], [1000, 25, false], [2000, 45, false], [4000, 35, false]]);

    // Copying again finds nothing left to fill.
    $aud->call('copyBone', 'right')->assertDispatched('toast', message: 'Left BC already has points at every Right BC frequency.');

    // Undo removes the copied points once, keeping one changed since.
    $id = collect($aud->get('undoStack'))->firstWhere('label', 'copy Right BC to Left (3 points)')['id'];
    $aud->call('storePoint', bonePoint(['ear' => 'left', 'frequency_hz' => 4000, 'db_hl' => 50]));
    $aud->call('undoStep', $id)
        ->assertDispatched('toast', message: 'Undone in part: copy Right BC to Left (3 points). 1 of 3 changed since and was kept.');
    expect($leftBone())->toBe([[2000, 45, false], [4000, 50, false]]);
    $aud->call('undoStep', $id)->assertNotDispatched('toast');
});

it('copies the selected curve type only and says when there is nothing to copy', function () {
    $session = newSession($this->patient);
    $base = ['audiology_session_id' => $session->id, 'lab_id' => $this->lab->id];
    AudiogramPoint::create([...bonePoint(['ear' => 'left', 'frequency_hz' => 1000, 'db_hl' => 15, 'curve_type' => 'MCL']), ...$base]);

    $aud = Volt::test('suite.audiometry', ['session' => $session]);
    $aud->call('copyBone', 'left')->assertDispatched('toast', message: 'No unmasked Left BC points to copy.');

    $aud->set('curve', 'MCL')->call('copyBone', 'left')
        ->assertDispatched('toast', message: 'Copied Left BC (MCL) to Right (1 point).');
    expect(AudiogramPoint::where('ear', 'right')->sole())->curve_type->value->toBe('MCL')->db_hl->toBe(15)->masked->toBeFalse();

    $aud->call('copyBone', 'both')->assertStatus(400);
});

it('undoes and redoes the last steps with Ctrl+Z / Ctrl+Y, ten deep', function () {
    $aud = Volt::test('suite.audiometry', ['session' => newSession($this->patient)]);
    $aud->call('storePoint', airPoint(['frequency_hz' => 1000, 'db_hl' => 35]))
        ->call('storePoint', airPoint(['frequency_hz' => 2000, 'db_hl' => 40]))
        ->call('storePoint', airPoint(['frequency_hz' => 2000, 'db_hl' => 45]));   // an edit

    $aud->assertSee('Undo: store Right AC 2 kHz 45 dB (Ctrl+Z)')->assertSee('Nothing to redo (Ctrl+Y)');
    $aud->call('undo')->assertDispatched('toast', message: 'Undone: store Right AC 2 kHz 45 dB.');
    expect(AudiogramPoint::firstWhere('frequency_hz', 2000)->db_hl)->toBe(40);
    $aud->call('undo');
    expect(AudiogramPoint::pluck('frequency_hz')->all())->toBe([1000]);

    $aud->assertSee('Redo: store Right AC 2 kHz 40 dB (Ctrl+Y)');
    $aud->call('redo')->assertDispatched('toast', message: 'Redone: store Right AC 2 kHz 40 dB.');
    expect(AudiogramPoint::firstWhere('frequency_hz', 2000)->db_hl)->toBe(40);

    // Something new clears the redo list.
    $aud->call('deletePointAt', 'right', 'air', 1000);
    expect($aud->get('redoStack'))->toBe([]);
    $aud->call('redo')->assertDispatched('toast', message: 'Nothing to redo.');
    $aud->call('undo')->assertDispatched('toast', message: 'Undone: remove Right AC 1 kHz (35 dB).');
    expect(AudiogramPoint::count())->toBe(2);

    // Twelve more steps: only the last ten can be undone.
    foreach ([125, 250, 500, 750, 1500, 3000, 4000, 6000, 8000, 125, 250, 500] as $i => $hz) {
        $aud->call('storePoint', airPoint(['ear' => 'left', 'frequency_hz' => $hz, 'db_hl' => 10 + $i]));
    }
    expect($aud->get('undoStack'))->toHaveCount(10);
    foreach (range(1, 10) as $ignored) {
        $aud->call('undo');
    }
    $aud->call('undo')->assertDispatched('toast', message: 'Nothing to undo.');
    expect(AudiogramPoint::where('ear', 'left')->orderBy('frequency_hz')->pluck('db_hl', 'frequency_hz')->all())->toBe([125 => 10, 250 => 11]);
});

it('undoes Del, the table, Clear and chart display changes, and shows the curve type it changed', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);
    seedCurves($aud);

    $aud->call('clearCurve')->assertDispatched('toast', fn ($event, $params) => $params['message'] === 'HL points cleared.' && $params['action']['label'] === 'Undo');
    expect(AudiogramPoint::count())->toBe(1);
    $aud->call('undo')->assertDispatched('toast', message: 'Undone: clear HL (17 points).');
    expect(AudiogramPoint::count())->toBe(18);

    $aud->call('setCell', 'left_air', 500, '')->call('undo');
    expect(AudiogramPoint::where(['ear' => 'left', 'conduction' => 'air', 'frequency_hz' => 500])->sole()->db_hl)->toBe(30);

    // Undoing an MCL step while HL is shown switches to MCL.
    $aud->set('curve', 'MCL')->call('deletePointAt', 'right', 'air', 1000)->set('curve', 'HL')
        ->call('undo')->assertSet('curve', 'MCL');
    expect(AudiogramPoint::where('curve_type', 'MCL')->count())->toBe(1);

    // Overlays and chart options are steps too, saved on the session when undone.
    $aud->set('curve', 'HL')->call('toggleOverlay', 'banana')->set('offsetBone', true);
    $aud->call('undo')->assertDispatched('toast', message: 'Undone: Offset bone symbols on.')->assertSet('offsetBone', false);
    $aud->call('undo')->assertDispatched('toast', message: 'Undone: show Speech banana.')->assertSet('overlays', []);
    expect($session->fresh()->counseling_overlays_json)->overlays->toBe([])->offset_bone->toBeFalse();
    $aud->call('redo')->assertSet('overlays', ['banana']);

    // Switching curve type or scale is not a step.
    $steps = count($aud->get('undoStack'));
    $aud->set('curve', 'UCL')->set('scale', 'who');
    expect($aud->get('undoStack'))->toHaveCount($steps);
});

it('rejects impossible thresholds and combinations', function (array $overrides) {
    $session = newSession($this->patient);

    Volt::test('suite.audiometry', ['session' => $session])->call('storePoint', airPoint($overrides))->assertHasErrors();

    expect(AudiogramPoint::count())->toBe(0);
})->with([
    'below -10 dB' => [['db_hl' => -15]],
    'above 120 dB' => [['db_hl' => 125]],
    'unknown frequency' => [['frequency_hz' => 1234]],
    'bone on free field' => [['ear' => 'ff1', 'conduction' => 'bone', 'transducer' => 'bone']],
    'air through bone conductor' => [['transducer' => 'bone']],
]);

it('stores no-response and HF points and switches the chart to HF', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('storePoint', airPoint(['frequency_hz' => 12500, 'transducer' => 'hf_phone', 'db_hl' => 90, 'no_response' => true]))
        ->assertSet('hf', true);

    expect(AudiogramPoint::sole()->no_response)->toBeTrue()
        ->and($session->fresh()->counseling_overlays_json['hf'])->toBeTrue();
});

it('deletes a point', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);
    $aud->call('storePoint', airPoint());

    $aud->call('deletePoint', 'right', 'air', 'HL', false, 1000);

    expect(AudiogramPoint::count())->toBe(0);
});

it('accepts quick-entry table values', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);

    $aud->call('setCell', 'left_bone', 2000, '15')
        ->call('setCell', 'right_air', 4000, '120 NR')
        ->call('setCell', 'ff1', 500, '25')
        ->assertHasNoErrors();

    expect(AudiogramPoint::where('conduction', 'bone')->sole())->ear->value->toBe('left')->db_hl->toBe(15)->transducer->value->toBe('bone')
        ->and(AudiogramPoint::where('frequency_hz', 4000)->sole()->no_response)->toBeTrue()
        ->and(AudiogramPoint::where('ear', 'ff1')->sole()->stimulus->value)->toBe('warble');

    $aud->call('setCell', 'left_bone', 2000, '')->call('setCell', 'right_air', 500, 'abc')->assertHasErrors('cell.right_air.500');

    expect(AudiogramPoint::count())->toBe(2);
});

it('writes table values into the selected curve type', function () {
    $session = newSession($this->patient);

    Volt::test('suite.audiometry', ['session' => $session])->set('curve', 'UCL')->call('setCell', 'right_air', 1000, '100');

    expect(AudiogramPoint::sole()->curve_type->value)->toBe('UCL');
});

it('saves counseling overlays and chart options on the session', function () {
    $session = newSession($this->patient);

    Volt::test('suite.audiometry', ['session' => $session])
        ->call('toggleOverlay', 'banana')
        ->call('toggleOverlay', 'phonemes')
        ->call('toggleOverlay', 'banana')
        ->set('offsetBone', true);

    expect($session->fresh()->counseling_overlays_json)
        ->overlays->toBe(['phonemes'])
        ->offset_bone->toBeTrue();
});

it('grades the PTA with the clinic degrees by default and says when 0.25 kHz is missing', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session])->assertSet('scale', 'clinic');
    foreach ([500 => 30, 1000 => 35, 2000 => 40, 4000 => 45] as $f => $db) {
        $aud->call('storePoint', airPoint(['frequency_hz' => $f, 'db_hl' => $db]));
    }

    $aud->assertSee('Clinic PTA needs air thresholds at 0.25 kHz')->assertSee('Right/FF1')->assertSee('Left/FF2');

    $aud->call('storePoint', airPoint(['frequency_hz' => 250, 'db_hl' => 25]))
        ->assertSee('35 dB HL')->assertSee('Mild to moderate');

    $aud->set('scale', 'bsa')->assertSee('Mild (BSA)');
});

it('switches to WHO or ASHA and remembers the choice for this user only', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session]);
    foreach ([250 => 25, 500 => 30, 1000 => 35, 2000 => 40, 4000 => 45] as $f => $db) {
        $aud->call('storePoint', airPoint(['frequency_hz' => $f, 'db_hl' => $db]));
    }

    $aud->set('scale', 'who')->assertSee('37.5 dB HL')->assertSee('Moderate (WHO)');
    $aud->set('scale', 'asha')->assertSee('37.5 dB HL')->assertSee('Mild (ASHA)');

    expect(auth()->user()->fresh()->hearing_scale)->toBe('asha')
        ->and($this->lab->fresh()->setting('audiogram.hearing_scale'))->toBeNull();

    Volt::test('suite.audiometry', ['session' => $session])->assertSet('scale', 'asha');
});

it('starts from the lab default scale until the user picks one', function () {
    $this->lab->update(['settings_json' => ['audiogram' => ['hearing_scale' => 'who']]]);
    auth()->user()->setRelation('lab', $this->lab->fresh());

    Volt::test('suite.audiometry', ['session' => newSession($this->patient)])->assertSet('scale', 'who');
});

it('draws the severity bands of the chosen scale', function () {
    $session = newSession($this->patient);
    $aud = Volt::test('suite.audiometry', ['session' => $session])->call('toggleOverlay', 'severity');

    $aud->set('scale', 'asha')->assertSee('Slight')->assertSee('Mod. severe');
    $aud->set('scale', 'bsa')->assertDontSee('Slight')->assertDontSee('Mod. severe')->assertSee('Profound');
});

it('rejects an unknown scale', function () {
    Volt::test('suite.audiometry', ['session' => newSession($this->patient)])->set('scale', 'nhs')->assertStatus(400);
});

it('saves tympanometry values per probe tone and suggests the Jerger type', function () {
    $session = newSession($this->patient);
    $imp = Volt::test('suite.tympanometry', ['session' => $session]);

    $imp->set('values.left.volume_ml', '0.57')
        ->set('values.left.pressure_dapa', '-160')
        ->set('values.left.compliance_ml', '0.35')
        ->set('values.left.gradient_dapa', '156')
        ->assertHasNoErrors()
        ->assertSee('Suggested: Type C')
        ->assertSee('Normal Compliance with Reduced Middle Ear Pressure Suggesting ETD')
        ->assertSee('Type Cs — Low Compliance with Reduced Middle Ear Pressure Suggesting ETD');

    $record = TympanometryRecord::sole();
    expect($record)->probe_hz->toBe(226)->ear->toBe('left')->pressure_dapa->toBe(-160)
        ->and((float) $record->compliance_ml)->toBe(0.35)
        ->and($record->patient_id)->toBe($this->patient->id);

    $imp->set('probe', 1000)->assertSet('values.left.pressure_dapa', '')->set('values.left.compliance_ml', '0.9');

    expect(TympanometryRecord::count())->toBe(2);
});

it('opens with a peak at 200 daPa and offers the matching wording', function () {
    Volt::test('suite.tympanometry', ['session' => newSession($this->patient)])
        ->set('values.right.compliance_ml', '0.8')->set('values.right.pressure_dapa', '200')->assertHasNoErrors()
        ->assertSee('Suggested: Type A')->assertSee('Type A with Elevated Positive Pressure')->assertDontSee('Type A — Type A')
        ->set('values.right.pressure_dapa', '-20')->set('values.right.compliance_ml', '1.67')->assertSee('Suggested: Type Ad');
});

it('validates tympanometry ranges', function () {
    $session = newSession($this->patient);

    Volt::test('suite.tympanometry', ['session' => $session])
        ->set('values.right.pressure_dapa', '-900')
        ->assertHasErrors('values.right.pressure_dapa');

    expect(TympanometryRecord::count())->toBe(0);
});

it('lets the clinician override the Jerger type and hand-edit the trace', function () {
    $session = newSession($this->patient);
    $imp = Volt::test('suite.tympanometry', ['session' => $session])
        ->set('values.right.pressure_dapa', '-28')
        ->set('values.right.compliance_ml', '0.33')
        ->set('values.right.gradient_dapa', '96')
        ->set('values.right.jerger_type', 'Cs')->assertHasNoErrors();
    expect(TympanometryRecord::sole()->jerger_type)->toBe('Cs');

    $imp->set('values.right.jerger_type', 'As');
    expect(TympanometryRecord::sole()->jerger_type)->toBe('As');

    $imp->call('toggleTraceEdit', 'right')->call('editTrace', 'right', 0, 1.5);
    $curve = TympanometryRecord::sole()->curve_points_json;
    expect(collect($curve)->firstWhere(0, 0)[1])->toBeGreaterThan(1.4);

    $imp->call('resetTrace', 'right');
    expect(TympanometryRecord::sole()->curve_points_json)->toBeNull();
});

it('records acoustic reflex thresholds and absent reflexes', function () {
    $session = newSession($this->patient);
    $imp = Volt::test('suite.tympanometry', ['session' => $session]);

    $imp->call('setReflex', 'right', 'ipsi', 1000, '95')
        ->call('setReflex', 'left', 'contra', 4000, 'NR')
        ->call('setReflex', 'right', 'ipsi', 500, 'loud')
        ->assertHasErrors('reflex.right.ipsi.500');

    expect(AcousticReflex::where('absent', true)->sole())->ear->toBe('left')->frequency_hz->toBe(4000)
        ->and(AcousticReflex::where('absent', false)->sole()->threshold_db)->toBe(95);

    $imp->call('setReflex', 'right', 'ipsi', 1000, '');
    expect(AcousticReflex::count())->toBe(1);
});

it('cannot touch another lab\'s session', function () {
    $otherLab = $this->createLab(['code' => 'LHC']);
    $foreign = app(App\Tenancy\TenantContext::class)->run($otherLab->id, fn () => newSession($this->createPatient($otherLab)));

    Volt::test('suite.audiometry', ['session' => $foreign])->assertForbidden();
    Volt::test('suite.tympanometry', ['session' => $foreign])->assertForbidden();
});

it('deletes a session with all its results', function () {
    $session = newSession($this->patient);
    Volt::test('suite.audiometry', ['session' => $session])->call('storePoint', airPoint());
    Volt::test('suite.tympanometry', ['session' => $session])->call('setReflex', 'right', 'ipsi', 1000, '95');

    Volt::test('pages.lab.suite', ['patient' => $this->patient, 'test' => 'aud'])->call('deleteSession');

    expect(AudiologySession::count())->toBe(0)->and(AudiogramPoint::count())->toBe(0)->and(AcousticReflex::count())->toBe(0);
});

it('shows the normal tympanometric ranges at the bottom of the IMP screen', function () {
    $imp = Volt::test('suite.tympanometry', ['session' => newSession($this->patient)]);

    $imp->assertSeeInOrder(['Acoustic reflex thresholds', 'Normal Tympanometric Ranges', 'Children (0-7y)', 'Adults (7y+)',
        'Pressure', '+50 to -150 daPa', '+50 to -50 daPa', 'Compliance', '0.2 to 1.6 ml', '0.3 to 1.6 ml', 'ECV', '0.4 to 1 ml', '0.6 to 2 ml',
        'Reference: British Society of Audiology'])
        ->assertDontSee('audiologycentrebwp')
        ->assertDontSee('These ranges are for the 226 Hz probe tone.');
    $imp->set('probe', 1000)->assertSee('These ranges are for the 226 Hz probe tone.');
});
