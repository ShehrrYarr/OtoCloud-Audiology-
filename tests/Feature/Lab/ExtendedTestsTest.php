<?php

use App\Models\AudiologySession;
use App\Models\DiagnosticModuleData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab);
    $this->session = AudiologySession::create(['patient_id' => $this->patient->id, 'session_datetime' => now()]);
});

it('opens every extended test tab in the Diagnostic Suite', function (string $group) {
    $this->get(route('lab.suite', ['patient' => $this->patient, 'test' => $group]))->assertOk();
})->with(['tf', 'speech', 'oae', 'abr', 'rem', 'hit', 'vo']);

it('saves values as they are entered and shows derived results', function () {
    Volt::test('suite.module', ['session' => $this->session, 'module' => 'sisi'])
        ->set('data.results.right.1000.level', '25')
        ->set('data.results.right.1000.heard', '16')
        ->assertHasNoErrors()
        ->assertSee('Positive');

    expect(DiagnosticModuleData::sole())
        ->module_key->toBe('sisi')
        ->lab_id->toBe($this->lab->id)
        ->payload_json->toBe(['results' => ['right' => [1000 => ['level' => 25, 'heard' => 16]]]]);
});

it('flags an out-of-range value and keeps the rest', function () {
    Volt::test('suite.module', ['session' => $this->session, 'module' => 'speech_table'])
        ->set('data.results.left.srt', '30')
        ->set('data.results.left.wrs', '140')
        ->assertHasErrors('data.results.left.wrs');

    expect(DiagnosticModuleData::sole()->payload_json)->toBe(['results' => ['left' => ['srt' => 30]]]);
});

it('rejects options that are not offered', function () {
    Volt::test('suite.module', ['session' => $this->session, 'module' => 'abris'])
        ->set('data.results.right.result', 'maybe')
        ->assertHasErrors('data.results.right.result');

    expect(DiagnosticModuleData::count())->toBe(0);
});

it('adds and removes list rows', function () {
    $component = Volt::test('suite.module', ['session' => $this->session, 'module' => 'speech_graph'])
        ->call('addRow', 'points')
        ->set('data.points.0.condition', 'right')
        ->set('data.points.0.level', '50')
        ->set('data.points.0.score', '64')
        ->call('addRow', 'points')
        ->assertSet('data.points.1.condition', 'right')
        ->set('data.points.1.level', '60')
        ->set('data.points.1.score', '84');

    expect(DiagnosticModuleData::sole()->payload_json['points'])->toHaveCount(2);

    $component->call('removeRow', 'points', 0);
    expect(DiagnosticModuleData::sole()->payload_json['points'])->toBe([['condition' => 'right', 'level' => 60, 'score' => 84]]);
});

it('clears a test', function () {
    $component = Volt::test('suite.module', ['session' => $this->session, 'module' => 'mld'])->set('data.so_no', '50');
    expect(DiagnosticModuleData::count())->toBe(1);

    $component->call('clear')->assertSet('data', []);
    expect(DiagnosticModuleData::count())->toBe(0);
});

it('uploads and removes video otoscopy pictures', function () {
    Storage::fake('lab_files');

    $component = Volt::test('suite.module', ['session' => $this->session, 'module' => 'video_otoscopy'])
        ->set('photos.right', [UploadedFile::fake()->image('r1.jpg'), UploadedFile::fake()->image('r2.jpg')])
        ->assertHasNoErrors();

    $paths = DiagnosticModuleData::sole()->payload_json['images']['right'];
    expect($paths)->toHaveCount(2);
    Storage::disk('lab_files')->assertExists($paths);
    expect($paths[0])->toStartWith("labs/{$this->lab->id}/sessions/{$this->session->id}/otoscopy/");

    $component->call('removeImage', 'right', 0);
    Storage::disk('lab_files')->assertMissing($paths[0]);
    expect(DiagnosticModuleData::sole()->payload_json['images']['right'])->toBe([$paths[1]]);
});

it('refuses non-images as otoscopy pictures', function () {
    Storage::fake('lab_files');

    Volt::test('suite.module', ['session' => $this->session, 'module' => 'video_otoscopy'])
        ->set('photos.left', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->assertHasErrors('photos.left.*');
});

it('keeps another lab\'s session out of reach', function () {
    $other = $this->createLab(['code' => 'LHC']);
    $foreign = app(App\Tenancy\TenantContext::class)->run($other->id, fn () => AudiologySession::create(['patient_id' => $this->createPatient($other)->id, 'session_datetime' => now()]));

    Volt::test('suite.module', ['session' => $foreign, 'module' => 'sisi'])->assertForbidden();
});

it('places the tuning fork tab directly below IMP', function () {
    $this->get(route('lab.suite', ['patient' => $this->patient, 'test' => 'tf']))->assertOk()
        ->assertSeeInOrder(['>AUD</a>', '>IMP</a>', '>TUNING FORK</a>', '>SPEECH</a>'], false)
        ->assertSee('Tuning Fork Tests')->assertSee('Rinne')->assertSee('Weber')->assertSee('Bing')->assertSee('Schwabach');
});

it('records tuning fork results at 512 Hz unless another fork is chosen', function () {
    $form = Volt::test('suite.module', ['session' => $this->session, 'module' => 'tuning_fork'])->assertSet('data.frequency', 512);

    // Choosing a fork alone is not a result.
    $form->set('data.frequency', '256')->assertHasNoErrors();
    expect(DiagnosticModuleData::count())->toBe(0);

    $form->set('data.frequency', '512')->set('data.weber', 'central')
        ->set('data.results.right.rinne', 'positive')->set('data.results.left.rinne', 'false_negative')->assertHasNoErrors();
    expect(DiagnosticModuleData::sole()->payload_json)->toEqual([
        'frequency' => 512, 'weber' => 'central',
        'results' => ['right' => ['rinne' => 'positive'], 'left' => ['rinne' => 'false_negative']],
    ]);

    $form->set('data.weber', 'sideways')->assertHasErrors('data.weber');

    $form->call('clear')->assertSet('data', ['frequency' => 512]);
    expect(DiagnosticModuleData::count())->toBe(0);
});
