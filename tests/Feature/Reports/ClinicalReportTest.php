<?php

use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\DiagnosticModuleData;
use App\Models\TympanometryRecord;
use App\Reports\ClinicalReport;
use App\Reports\ReportContext;
use App\Reports\WrittenReport;
use App\Support\Demo\SampleClinicData;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'ACB', 'name' => 'Audiology Center Bahawalpur']);
    $this->lab->update(['phone' => '062-2881234']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab, ['first_name' => 'Sample', 'last_name' => 'Patient', 'person_id' => '01012601', 'gender' => 'male', 'birth_date' => '1997-03-01']);
    $this->session = AudiologySession::create(['patient_id' => $this->patient->id, 'session_datetime' => '2026-12-17 16:30:00']);
});

function storeAir(AudiologySession $session, string $ear, array $levels, array $extra = []): void
{
    foreach ($levels as $hz => $db) {
        AudiogramPoint::create(['audiology_session_id' => $session->id, 'ear' => $ear, 'conduction' => 'air', 'frequency_hz' => $hz, 'db_hl' => $db, ...$extra]);
    }
}

function storeTymp(AudiologySession $session, string $ear, ?int $pressure, ?float $compliance, int $probe = 226): void
{
    TympanometryRecord::create(['audiology_session_id' => $session->id, 'patient_id' => $session->patient_id, 'ear' => $ear, 'probe_hz' => $probe,
        'volume_ml' => 1.2, 'pressure_dapa' => $pressure, 'compliance_ml' => $compliance, 'recorded_at' => now()]);
}

function storeModule(AudiologySession $session, string $key, array $payload): void
{
    DiagnosticModuleData::create(['audiology_session_id' => $session->id, 'module_key' => $key, 'payload_json' => $payload]);
}

function reportContext(AudiologySession $session): ReportContext
{
    return ReportContext::forSession(AudiologySession::findOrFail($session->id));
}

function reportLines(AudiologySession $session): array
{
    return collect((new WrittenReport(reportContext($session)))->lines())->map(fn ($l) => $l['text'])->all();
}

/** Titles of the pages after page 1. */
function pageTitles(AudiologySession $session, string $paper = 'letterhead'): array
{
    return collect(ClinicalReport::layout(reportContext($session), $paper)['pages'])->skip(1)
        ->map(fn ($p) => collect($p['blocks'])->firstWhere('type', 'title')['options']['text'])->values()->all();
}

it('writes page 1 like the clinic\'s own sheet', function () {
    storeAir($this->session, 'right', [250 => 10, 500 => 10, 1000 => 15, 2000 => 10, 4000 => 10, 8000 => 5]);
    storeAir($this->session, 'left', [250 => 15, 500 => 10, 1000 => 10, 2000 => 10, 4000 => 10, 8000 => 5]);
    storeTymp($this->session, 'right', -4, 0.66);
    storeTymp($this->session, 'left', -4, 0.91);
    storeModule($this->session, 'tuning_fork', ['frequency' => 512, 'weber' => 'central', 'results' => ['right' => ['rinne' => 'positive'], 'left' => ['rinne' => 'positive']]]);

    Volt::test('suite.report', ['session' => $this->session])
        ->call('saveLine', 'history', 'Reduced hearing in both ears for one year.')
        ->call('saveLine', 'otoscopy_right', 'Clear Canal, intact TM')
        ->call('saveLine', 'otoscopy_left', 'Clear Canal, intact TM')
        ->call('saveLine', 'plan', 'Refer back to Dr. Example')
        ->assertHasNoErrors();

    $this->get(route('lab.reports.preview', $this->session))->assertOk()->assertSeeInOrder([
        'Name:', 'Mr. Sample Patient', '17-December-2026', '29y/Male', 'ACB-01012601',
        'Reduced hearing in both ears',
        'Clinical Examinations, Pure Tone Audiometry, Tympanometry and Tuning Fork tests done for hearing and middle ear evaluation.',
        'Otoscopic Examinations:', 'Clear Canal, intact TM',
        'Tuning Fork Tests:', 'Rinne:', 'Positive', 'Weber:', 'Central',
        'Tympanometry:', 'Right:', 'Normal Tympanogram.', 'Left:', 'Normal Tympanogram.',
        'Pure Tone Audiometry:', 'Right:', 'Hearing threshold levels are within normal range.', 'Left:', 'Hearing threshold levels are within normal range.',
        'Management Plan:', 'Refer back to Dr. Example',
        'PURE TONE AUDIOGRAM', 'Thursday, December 17, 2026', 'TYMPANOGRAM', 'Normal Tympanometric Ranges',
    ])->assertDontSee('Bing')->assertDontSee('Schwabach')->assertDontSee('512 Hz')->assertDontSee('Bilateral');
});

it('prints one page for each test done, and tuning fork on page 1 only', function () {
    expect(pageTitles($this->session))->toBe([]);

    storeModule($this->session, 'tuning_fork', ['frequency' => 512, 'weber' => 'left']);
    storeModule($this->session, 'wr_comments', ['general' => 'Reliable.']);
    expect(pageTitles($this->session))->toBe([]);

    storeAir($this->session, 'right', [1000 => 40]);
    storeTymp($this->session, 'right', 0, 0.8);
    storeTymp($this->session, 'right', 0, 1.8, 1000);
    storeModule($this->session, 'abris', ['results' => ['right' => ['result' => 'pass', 'level' => 35], 'left' => ['result' => 'refer']]]);
    storeModule($this->session, 'otoscopy', ['right_findings' => ['intact_tm', 'clear_canal'], 'left_findings' => ['wax_partial', 'perforation'], 'left_notes' => 'dry']);
    storeModule($this->session, 'teoae', ['summary' => ['right' => ['result' => 'not_tested']]]);
    expect(pageTitles($this->session))->toBe(['PURE TONE AUDIOGRAM', 'TYMPANOGRAM', 'TYMPANOGRAM', 'ABR']);

    expect(reportLines($this->session))->toMatchArray([
        'otoscopy_right' => 'Clear Canal, intact T.M', 'otoscopy_left' => 'Wax (partial), T.M perforation, dry',
        'imp_left' => 'Not tested.', 'aud_left' => 'Not tested.',
        'abris_right' => 'Pass at 35 dB nHL.', 'abris_left' => 'Refer.', 'wr_comments_general' => 'Reliable.',
    ])->not->toHaveKey('teoae_right');
});

it('prints otoscopy above the tuning fork tests, only for the ears examined', function () {
    $page = fn () => $this->get(route('lab.reports.preview', $this->session))->assertOk();
    $page()->assertDontSee('Otoscopic Examinations');

    storeModule($this->session, 'tuning_fork', ['weber' => 'central']);
    storeModule($this->session, 'otoscopy', ['left_findings' => ['clear_canal', 'intact_tm']]);
    $page()->assertSeeInOrder(['Clinical Examinations and Tuning Fork tests done', 'Otoscopic Examinations:', 'Left :', 'Clear Canal, intact T.M', 'Tuning Fork Tests:'])
        ->assertDontSee('<b>Right :</b>', false);

    // Wording typed on the Report tab wins.
    Volt::test('suite.report', ['session' => $this->session->fresh()])->call('saveLine', 'otoscopy_left', 'Clear, normal TM');
    $page()->assertSee('Clear, normal TM')->assertDontSee('Clear Canal, intact T.M');
});

it('prints otoscopy findings with the pictures, and in the older full report', function () {
    storeModule($this->session, 'otoscopy', ['right_findings' => ['effusion']]);
    $full = fn () => $this->get(route('lab.reports.preview', [$this->session, 'template' => 'full']))->assertOk();
    $full()->assertSeeInOrder(['Otoscopic Examinations', 'Findings:', 'Fluid behind T.M'])->assertDontSee('No pictures.');

    expect(pageTitles($this->session))->toBe([]);
    storeModule($this->session, 'video_otoscopy', ['images' => ['right' => ['missing.png']], 'right_notes' => 'Air bubbles']);
    expect(pageTitles($this->session->fresh()))->toBe(['VIDEO OTOSCOPY']);
    $this->get(route('lab.reports.preview', $this->session))->assertSeeInOrder(['VIDEO OTOSCOPY', 'Findings:', 'Fluid behind T.M', 'Air bubbles']);
});

it('describes hearing levels without overstating them', function (array $levels, string $expected, array $extra = []) {
    storeAir($this->session, 'right', $levels, $extra);
    expect(reportLines($this->session)['aud_right'])->toBe($expected);
})->with([
    'normal' => [[250 => 20, 500 => 20, 1000 => 15, 2000 => 20, 4000 => 20], 'Hearing threshold levels are within normal range.'],
    'normal average, raised 8 kHz' => [[250 => 10, 500 => 10, 1000 => 10, 2000 => 10, 4000 => 10, 8000 => 60], 'Hearing threshold levels are within normal range from 250 Hz to 4 kHz, with raised thresholds at 8 kHz.'],
    'moderate' => [[250 => 50, 500 => 50, 1000 => 50, 2000 => 50, 4000 => 50], 'Moderate hearing loss. Bone conduction not tested.'],
    'too few frequencies' => [[1000 => 60], 'Raised thresholds at 1 kHz. Not enough thresholds for a pure tone average.'],
    'no response is never normal' => [[250 => 20, 500 => 20, 1000 => 20, 2000 => 20, 4000 => 20], 'Profound hearing loss. Bone conduction not tested.', ['no_response' => true]],
]);

it('names the type of loss on a line for each ear', function () {
    $all = fn (int $db) => array_fill_keys([250, 500, 1000, 2000, 4000], $db);
    $print = fn () => preg_replace('/\s+/', ' ', strip_tags($this->get(route('lab.reports.preview', $this->session))->assertOk()->getContent()));
    foreach (['right', 'left'] as $ear) {
        storeAir($this->session, $ear, $all(50));
        storeAir($this->session, $ear, $all(45), ['conduction' => 'bone']);
    }

    expect($print())->toContain('Right: Moderate sensorineural hearing loss.')->toContain('Left: Moderate sensorineural hearing loss.')->not->toContain('Bilateral');
    $form = Volt::test('suite.report', ['session' => $this->session])
        ->assertSee('AC 50 dB HL (average of 0.25–4 kHz) · BC 45 dB HL · gap 5 dB')
        ->assertDontSee('Needs your review');

    // Edited wording is printed as typed; the values are never printed.
    $form->call('saveLine', 'aud_left', 'Moderate loss, see comments.');
    expect($print())->toContain('Right: Moderate sensorineural hearing loss.')->toContain('Left: Moderate loss, see comments.')
        ->not->toContain('gap 5 dB');
});

it('names where the loss is when part of the curve is normal, with the type it has there', function (array $air, array $bone, string $expected) {
    storeAir($this->session, 'right', $air);
    storeAir($this->session, 'right', $bone, ['conduction' => 'bone']);
    expect(reportLines($this->session)['aud_right'])->toBe($expected);
})->with([
    'high only' => [[250 => 15, 500 => 15, 1000 => 20, 2000 => 25, 4000 => 60], [500 => 10, 1000 => 15, 2000 => 20, 4000 => 55], 'Moderately severe high frequency sensorineural hearing loss.'],
    'mid and high' => [[250 => 15, 500 => 20, 1000 => 30, 2000 => 40, 4000 => 55], [500 => 15, 1000 => 30, 2000 => 40, 4000 => 50], 'Mild to moderate sensorineural hearing loss at mid and high frequencies.'],
    'low only' => [[250 => 45, 500 => 35, 1000 => 20, 2000 => 15, 4000 => 15], [250 => 10, 500 => 10, 1000 => 10, 2000 => 10, 4000 => 10], 'Mild to moderate low frequency conductive hearing loss.'],
    'rising, read from the milder side' => [[250 => 75, 500 => 70, 1000 => 55, 2000 => 45, 4000 => 35], [500 => 65, 1000 => 55, 2000 => 45, 4000 => 35], 'Mild to moderate to severe sensorineural hearing loss.'],
    'bone missing where the loss is' => [[250 => 15, 500 => 15, 1000 => 20, 2000 => 20, 4000 => 60], [500 => 10, 1000 => 15, 2000 => 20], 'Moderately severe high frequency hearing loss.'],
]);

it('asks for a review when the averages fit no type, until the sentence is edited', function () {
    $all = fn (int $db) => array_fill_keys([250, 500, 1000, 2000, 4000], $db);
    storeAir($this->session, 'right', $all(30));
    storeAir($this->session, 'right', $all(24), ['conduction' => 'bone']);

    expect(reportLines($this->session)['aud_right'])->toBe('Mild hearing loss.');
    Volt::test('suite.report', ['session' => $this->session])
        ->assertSee('Needs your review.')->assertSee('the gap is under 10 dB')
        ->call('saveLine', 'aud_right', 'Mild sensorineural hearing loss.')
        ->assertDontSee('Needs your review.');
    $this->get(route('lab.reports.preview', $this->session))->assertSee('Mild sensorineural hearing loss.')->assertDontSee('Needs your review');
});

it('uses the scale the lab has chosen', function () {
    storeAir($this->session, 'right', array_fill_keys([500, 1000, 2000, 4000], 60));
    storeAir($this->session, 'right', array_fill_keys([500, 1000, 2000, 4000], 20), ['conduction' => 'bone']);
    expect(reportLines($this->session)['aud_right'])->toContain('Not enough thresholds'); // the average needs 250 Hz

    $this->lab->update(['settings_json' => ['audiogram' => ['hearing_scale' => 'asha']]]);
    expect(reportLines($this->session)['aud_right'])->toBe('Moderately severe mixed hearing loss.');
});

it('prints the clinic\'s text for each tympanogram type', function (?int $pressure, ?float $compliance, string $expected) {
    storeTymp($this->session, 'left', $pressure, $compliance);
    expect(reportLines($this->session)['imp_left'])->toBe($expected.'.');
})->with([
    [-4, 0.9, 'Normal Tympanogram'], [0, 0.25, 'Low Compliance'], [0, 2.4, 'High Compliance'],
    [null, 0.1, 'Flat Tympanogram with Normal Ear Canal Volume Suggesting OME'],   // volume 1.2 ml, adult
    [-20, 1.67, 'High Compliance'], [80, 0.9, 'Type A with Elevated Positive Pressure'], [-60, 1.9, 'High Compliance with Reduced Middle Ear Pressure Suggesting ETD'],
    [-220, 0.6, 'Normal Compliance with Reduced Middle Ear Pressure Suggesting ETD'],
    [-220, 0.25, 'Low Compliance with Reduced Middle Ear Pressure Suggesting ETD'],
]);

it('uses the normal ranges for the age on the test day on every page of the report', function () {
    storeTymp($this->session, 'right', -120, 0.25);
    $this->patient->update(['birth_date' => '2023-01-01']);
    expect(reportLines($this->session)['imp_right'])->toBe('Normal Tympanogram.');
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'full']))->assertSee('Type: <b>A</b>', false);

    $this->patient->update(['birth_date' => '1990-01-01']);
    expect(reportLines($this->session->fresh())['imp_right'])->toBe('Low Compliance with Reduced Middle Ear Pressure Suggesting ETD.');
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'full']))->assertSee('Type: <b>Cs</b>', false);
});

it('chooses the Type B text by ear canal volume and age on the test day', function () {
    storeTymp($this->session, 'right', null, 0.1);
    // Still 6 on the day of the test (17 December), 7 the day after.
    $this->patient->update(['birth_date' => '2019-12-18']);
    expect(reportLines($this->session)['imp_right'])->toBe('Flat Tympanogram with Large Ear Canal Volume Suggesting T.M Perforation.');

    $this->patient->update(['birth_date' => '2019-12-17']);
    expect(reportLines($this->session)['imp_right'])->toBe('Flat Tympanogram with Normal Ear Canal Volume Suggesting OME.');

    // Below the normal volume: the same words on the report and the IMP screen.
    TympanometryRecord::query()->update(['volume_ml' => 0.3]);
    expect(reportLines($this->session)['imp_right'])->toBe('Flat Tympanogram with Reduced ECV Suggesting Wax.');
    Volt::test('suite.tympanometry', ['session' => $this->session->fresh()])->assertSee('Flat Tympanogram with Reduced ECV Suggesting Wax');

    TympanometryRecord::query()->update(['volume_ml' => null]);
    expect(reportLines($this->session)['imp_right'])->toBe('Flat Tympanogram.');
});

it('keeps edited wording and points out results that changed since', function () {
    storeTymp($this->session, 'right', -4, 0.7);
    $form = Volt::test('suite.report', ['session' => $this->session])->assertSee('Normal Tympanogram');

    $form->call('saveLine', 'imp_right', 'Normal middle ear function.')->assertSee('Back to automatic text');
    expect(reportLines($this->session)['imp_right'])->toBe('Normal middle ear function.');

    TympanometryRecord::query()->update(['pressure_dapa' => -250]);
    Volt::test('suite.report', ['session' => $this->session->fresh()])
        ->assertSee('Normal middle ear function.')
        ->assertSee('The suggested text changed after you edited this.')
        ->call('useAutomatic', 'imp_right')
        ->assertDontSee('The suggested text changed after you edited this.');
    expect($this->session->fresh()->report_json)->toBeNull();

    // Emptying a box also goes back to the automatic text; unknown boxes are refused.
    $form = Volt::test('suite.report', ['session' => $this->session->fresh()]);
    $form->call('saveLine', 'imp_right', 'x')->call('saveLine', 'imp_right', '');
    expect(reportLines($this->session)['imp_right'])->toBe('Normal Compliance with Reduced Middle Ear Pressure Suggesting ETD.');
    $form->call('saveLine', 'imp_right', str_repeat('x', 3001))->assertHasErrors('line.imp_right');
    expect($this->session->fresh()->report_json)->toBeNull();
    $form->call('saveLine', 'made_up', 'x')->assertStatus(400);
});

it('starts the plan with the referring doctor, then the recommendations', function () {
    $this->session->update(['recommendations' => 'Re-test in 3 months']);
    expect(reportLines($this->session)['plan'])->toBe('Re-test in 3 months'); // no referring doctor

    $doctor = App\Models\Doctor::create(['name' => 'Dr. Test Example']);
    $this->patient->update(['referring_doctor_id' => $doctor->id]);
    expect(reportLines($this->session->fresh())['plan'])->toBe("Refer back to Dr. Test Example\nRe-test in 3 months");
    $this->get(route('lab.reports.preview', $this->session))
        ->assertSeeInOrder(['Management Plan:', 'Refer back to <b>Dr. Test Example</b>', 'Re-test in 3 months'], false)
        ->assertDontSee('Referred by');

    // Already typed in the recommendations: not repeated, and left where it was typed.
    $this->session->update(['recommendations' => "Re-test in 3 months\nrefer back to Dr. Test Example."]);
    expect(reportLines($this->session->fresh())['plan'])->toBe("Re-test in 3 months\nrefer back to Dr. Test Example.");

    // Another doctor whose name only starts the same doesn't count.
    $this->session->update(['recommendations' => 'Refer back to Dr. Test Examples']);
    expect(reportLines($this->session->fresh())['plan'])->toBe("Refer back to Dr. Test Example\nRefer back to Dr. Test Examples");
});

it('keeps a deleted referral deleted, and can put it back', function () {
    $doctor = App\Models\Doctor::create(['name' => 'Dr. Test Example']);
    $this->patient->update(['referring_doctor_id' => $doctor->id]);
    $form = Volt::test('suite.report', ['session' => $this->session->fresh()])->assertDontSeeHtml('addReferral()');

    $form->call('saveLine', 'plan', '')->assertSeeHtml('addReferral()');
    expect(reportLines($this->session->fresh())['plan'])->toBe('');
    $this->get(route('lab.reports.preview', $this->session))->assertDontSee('Refer back to')->assertDontSee('Management Plan:');

    $form->call('useAutomatic', 'plan');
    expect(reportLines($this->session->fresh())['plan'])->toBe('Refer back to Dr. Test Example')
        ->and($this->session->fresh()->report_json)->toBeNull();

    $form->call('saveLine', 'plan', 'Hearing aid trial')->call('addReferral')->call('addReferral')->assertDontSeeHtml('addReferral()');
    expect(reportLines($this->session->fresh())['plan'])->toBe("Refer back to Dr. Test Example\nHearing aid trial");
});

it('keeps plans edited before the referral was automatic', function () {
    $doctor = App\Models\Doctor::create(['name' => 'Dr. Test Example']);
    $this->patient->update(['referring_doctor_id' => $doctor->id]);
    $saved = fn (string $text) => $this->session->update(['recommendations' => 'Re-test', 'report_json' => ['text' => ['plan' => ['text' => $text, 'auto' => 'Re-test']]]]);

    $saved('My own plan');
    Volt::test('suite.report', ['session' => $this->session->fresh()])->assertSee('The suggested text changed')->assertSeeHtml('addReferral()');
    expect(reportLines($this->session->fresh())['plan'])->toBe('My own plan');

    // Added with the button, below the recommendations: the same items, so nothing to point out.
    $saved("Re-test\nRefer back to Dr. Test Example");
    Volt::test('suite.report', ['session' => $this->session->fresh()])->assertDontSee('The suggested text changed');
});

it('centres the test names on their pages, beside the date', function () {
    storeAir($this->session, 'right', [500 => 10, 1000 => 10, 2000 => 10]);
    storeTymp($this->session, 'right', -4, 0.7);
    $layout = App\Reports\ClinicalReport::layout(App\Reports\ReportContext::forSession($this->session->fresh()), 'letterhead');
    [$pageWidth] = App\Reports\Layout::size('portrait', $layout['size']);

    // The hearing level is on page 1 in words, so the audiogram page has no PTA row.
    expect(collect($layout['pages'])->flatMap(fn ($p) => $p['blocks'])->pluck('type'))->not->toContain('pta')->toContain('legend');

    foreach (array_slice($layout['pages'], 1) as $page) {
        $blocks = collect($page['blocks'])->keyBy('type');
        expect($blocks['title']['options']['align'])->toBe('center')
            ->and($blocks['title']['x'] + $blocks['title']['w'] / 2)->toEqualWithDelta($pageWidth / 2, 0.02)
            ->and($blocks['title']['x'] + $blocks['title']['w'])->toBeLessThanOrEqual($blocks['date']['x'] + 0.01);
    }
});

it('has a Report tab, last in the suite', function () {
    $this->get(route('lab.suite', ['patient' => $this->patient, 'test' => 'report']))->assertOk()
        ->assertSeeInOrder(['>ABR</a>', '>VIDEO</a>', '>REPORT</a>'], false)->assertSee('History and complaint')->assertSee('Management Plan');
});

it('leaves the letterhead blank, prints it, or uses the whole page', function () {
    storeAir($this->session, 'right', [1000 => 40]);
    $url = fn (?string $paper) => route('lab.reports.preview', [$this->session, 'paper' => $paper]);

    // The lab's phone number only appears in the printed header.
    $this->get(route('lab.reports.preview', $this->session))->assertSee('Left blank for your printed header')->assertDontSee('062-2881234')->assertDontSee('class="oto-frame', false);
    $this->get($url('full'))->assertSee('Tel: 062-2881234')->assertSee('class="oto-frame is-footer', false)->assertSee('Page <span class="r-page">1</span> of <span class="r-pages">2</span>', false)->assertDontSee('Left blank for your printed header');
    $this->get($url('plain'))->assertDontSee('062-2881234')->assertDontSee('class="oto-frame', false)->assertDontSee('Left blank for your printed header');
    $this->get($url('nonsense'))->assertOk()->assertSee('Left blank for your printed header');
});

it('keeps every page inside the margins, without overlaps', function (string $paper, array $settings) {
    $this->lab->update(['settings_json' => ['reports' => $settings]]);
    $session = app(SampleClinicData::class)->addSession($this->patient, 'aswad', now()->subDay(), 'ADM');
    [$top, $bottom] = ClinicalReport::margins($this->lab->fresh(), $paper);
    [$width, $height] = App\Reports\Layout::size('portrait', ClinicalReport::size($this->lab->fresh()));

    foreach (ClinicalReport::layout(reportContext($session), $paper)['pages'] as $n => $page) {
        foreach ($page['blocks'] as $i => $a) {
            expect($a['x'] + $a['w'])->toBeLessThanOrEqual($width - 9.9)->and($a['y'] + $a['h'])->toBeLessThanOrEqual($height);
            expect($a['h'])->toBeGreaterThan(4)->and($a['y'])->toBeGreaterThanOrEqual($top)->and($a['y'] + $a['h'])->toBeLessThanOrEqual($height - $bottom + 0.01, "page {$n}: {$a['type']}");
            foreach (array_slice($page['blocks'], $i + 1) as $b) {
                $overlap = $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] - 0.01 && $b['y'] < $a['y'] + $a['h'] - 0.01;
                expect($overlap)->toBeFalse("page {$n}: {$a['type']} overlaps {$b['type']}");
            }
        }
    }
})->with([
    'clinic paper' => ['letterhead', []],
    'largest letterhead' => ['letterhead', ['letterhead_top' => 70, 'letterhead_bottom' => 79]],
    'A4 letterhead' => ['letterhead', ['paper_size' => 'a4']],
    'A4 printed header' => ['full', ['paper_size' => 'a4']],
    'printed header' => ['full', []],
    'whole page' => ['plain', []],
]);

it('offers the paper choice in the print wizard, for this report only', function () {
    Volt::test('pages.lab.reports', ['sessionId' => $this->session->id])
        ->assertSet('templateKey', 'clinical')
        ->assertSee('Letterhead paper (header and footer left blank)')
        ->assertDontSee('Open in designer')
        ->set('paper', 'plain')
        ->assertSee(e(route('lab.reports.pdf', [$this->session, 'template' => 'clinical', 'paper' => 'plain'])), false)
        ->set('paper', 'nonsense')->assertSet('paper', 'letterhead')
        ->call('chooseTemplate', 'audiogram')
        ->assertDontSee('Letterhead paper (header and footer left blank)')
        ->assertSee('Open in designer');

    // Its pages depend on the session, so the designer doesn't offer it.
    Volt::test('pages.lab.report-designer', ['templateKey' => 'clinical'])->assertSet('templateKey', 'audiogram')->assertDontSee('Clinical report');
});

it('chooses the paper size, and keeps enough room for results on smaller paper', function () {
    $this->lab->update(['settings_json' => ['reports' => ['paper_size' => 'a4', 'letterhead_top' => 70, 'letterhead_bottom' => 90]]]);
    $page = Volt::test('pages.lab.settings')->assertSet('paper_size', 'a4')->assertSee(route('lab.header-footer'), false)
        ->set('paper_size', 'a3')->call('save')->assertHasErrors('paper_size')
        ->set('paper_size', 'a4')->call('save')->assertHasNoErrors();
    expect(ClinicalReport::margins($this->lab->fresh(), 'letterhead'))->toBe([70.0, 90.0]);

    $page->set('paper_size', 'letter')->call('save')->assertHasNoErrors();
    [$top, $bottom] = ClinicalReport::margins($this->lab->fresh(), 'letterhead');
    expect(ClinicalReport::size($this->lab->fresh()))->toBe('letter')->and($top)->toBe(70.0)
        ->and(279.4 - $top - $bottom)->toBeGreaterThanOrEqual(ClinicalReport::MIN_CONTENT - 0.01);
});

it('gives patients the same report with the printed header', function () {
    $customer = $this->createCustomer($this->lab);
    $session = AudiologySession::create(['patient_id' => App\Models\Patient::where('user_id', $customer->id)->sole()->id, 'session_datetime' => now(), 'status' => 'final']);
    storeAir($session, 'right', [1000 => 40]);
    $this->lab->update(['settings_json' => ['reports' => ['default_template' => 'tympanogram']]]);
    $this->actingAs($customer)->get(route('portal.reports.preview', $session))->assertOk()
        ->assertSee('062-2881234')->assertSee('Pure Tone Audiometry:')->assertDontSee('Left blank for your printed header')->assertDontSee('paper-switch', false);
});

it('makes the report the default of labs that had chosen another, and remembers it', function () {
    $this->lab->update(['settings_json' => ['reports' => ['default_template' => 'combined', 'signatory_name' => 'Dr. A'], 'client_categories' => ['Adult']]]);
    $migration = require database_path('migrations/2026_12_28_000100_add_clinical_report.php');
    $migration->down();
    $migration->up();

    $lab = $this->lab->fresh();
    expect(app(App\Reports\TemplateRepository::class)->defaultKey($lab))->toBe('clinical')
        ->and($lab->setting('reports.previous_default_template'))->toBe('combined')
        ->and($lab->setting('reports.signatory_name'))->toBe('Dr. A')
        ->and($lab->setting('client_categories'))->toBe(['Adult']);
});

it('prints on Letter paper, or on A4 for labs that use it', function () {
    $url = route('lab.reports.preview', $this->session);
    $this->get($url)->assertSee('size: letter portrait', false)->assertSee('oto-page  is-letter', false);

    $sent = null;
    app()->bind(App\Reports\Pdf\PdfRenderer::class, function () use (&$sent) {
        return new class($sent) implements App\Reports\Pdf\PdfRenderer
        {
            public function __construct(private &$sent) {}

            public function render(string $html, string $orientation = 'portrait', string $size = 'a4'): string
            {
                $this->sent = [$size, str_contains($html, 'data:font/ttf;base64,')];

                return '%PDF-fake';
            }
        };
    });
    $this->get(route('lab.reports.pdf', $this->session))->assertOk();
    expect($sent)->toBe(['letter', true]);

    // Other templates stay on A4. Their header is the same, so its font comes with them.
    $this->get(route('lab.reports.pdf', [$this->session, 'template' => 'audiogram']))->assertOk();
    expect($sent)->toBe(['a4', true]);

    $this->lab->update(['settings_json' => ['reports' => ['paper_size' => 'a4']]]);
    $this->get($url)->assertSee('size: A4 portrait', false)->assertDontSee('oto-page  is-letter', false);
    $this->get(route('lab.reports.pdf', $this->session))->assertOk();
    expect($sent)->toBe(['a4', true]);
});

it('adds a title for adults only', function (array $patient, string $expected) {
    $this->patient->update($patient);
    $this->get(route('lab.reports.preview', $this->session))->assertSee('<span>Name:</span> '.$expected.'</td>', false);
})->with([
    'man' => [[], 'Mr. Sample Patient'],
    'woman' => [['gender' => 'female'], 'Ms. Sample Patient'],
    'other' => [['gender' => 'other'], 'Sample Patient'],
    '18 on the test day' => [['birth_date' => '2008-12-17'], 'Mr. Sample Patient'],
    '18 the day after' => [['birth_date' => '2008-12-18'], 'Sample Patient'],
    'title typed in the name' => [['first_name' => 'Dr. Sample'], 'Dr. Sample Patient'],
]);

it('prints otoscopy on one line, long findings on lines of their own, and the doctor in bold', function () {
    $doctor = App\Models\Doctor::create(['name' => 'Dr. Test <Example>']);
    $this->patient->update(['referring_doctor_id' => $doctor->id]);
    $form = Volt::test('suite.report', ['session' => $this->session->fresh()])
        ->call('saveLine', 'otoscopy_right', 'Clear canal')->call('saveLine', 'otoscopy_left', 'Wax')
        ->call('saveLine', 'plan', 'Refer back to Dr. Test <Example>');

    $page = fn () => $this->get(route('lab.reports.preview', $this->session))->assertOk();
    $page()->assertSee('class="r-otoscopy"', false)->assertSee('Refer back to <b>Dr. Test &lt;Example&gt;</b>', false)->assertDontSee('Referred by:');

    $form->call('saveLine', 'otoscopy_left', str_repeat('Long finding. ', 12));
    $page()->assertDontSee('class="r-otoscopy"', false)->assertSee('<b>Left: </b>Long finding.', false);
});
