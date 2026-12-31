<?php

use App\DeviceTests\DeviceResults;
use App\DeviceTests\DeviceTestInbox;
use App\Models\AudiologySession;
use App\Models\DeviceTest;
use App\Models\DiagnosticModuleData;
use App\Reports\ReportContext;
use App\Reports\WrittenReport;
use App\Reports\ClinicalReport;
use App\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

/* ABR and OAE tabs: reviewing the Sentiero's curves, and what gets printed. All people and curves are invented. */

/** A flat curve with one 300 nV peak at 6 ms and a 100 nV dip one millisecond later. */
function curveSamples(): array
{
    $samples = array_fill(0, 256, 0);
    foreach ([95 => 60, 96 => 60, 97 => 60, 111 => -20, 112 => -20, 113 => -20] as $i => $v) {
        $samples[$i] = $v;
    }

    return $samples;
}

function abrPayload(array $levels, array $changes = []): array
{
    return ['duration_s' => 60, 'result_code' => 30719, 'preset' => '', 'device' => ['model' => 'Sentiero Test', 'firmware' => '1', 'serial' => '7'], ...$changes,
        'abr' => ['sample_rate' => 16000, 'plot_end' => 240, 'rate_hz' => 20.1, 'stimulus_code' => $changes['stimulus'] ?? 101, 'polarity_code' => 2, 'max_frames' => 3000,
            'traces' => array_map(fn (int $level, ?string $by) => ['level' => $level, 'masking' => 0, 'frames' => 1800, 'rejected_frames' => 0, 'impedances' => [49, 38], 'residual_noise' => 41,
                'scale' => 5, 'samples' => curveSamples(), 'marks' => $by ? [['wave' => 'V', 'ms' => 6.0, 'placed_by' => $by]] : []], array_keys($levels), $levels)]];
}

function teoaePayload(int $code): array
{
    return ['duration_s' => 60, 'result_code' => $code, 'preset' => '', 'device' => ['model' => 'Sentiero Test', 'firmware' => '1', 'serial' => '7'],
        'teoae' => ['sample_rate' => 16000, 'bin_hz' => 125, 'waves' => array_fill(0, 2, ['scale' => 0.5, 'samples' => array_fill(0, 208, 4)]), 'signal_bins' => array_fill(0, 64, 30),
            'noise_bins' => array_fill(0, 64, 10), 'artefact' => 0, 'stability' => 98, 'frames' => 500, 'signal' => 9, 'noise' => 3]];
}

beforeEach(function () {
    $this->lab = $this->createLab();
    $this->patient = $this->createPatient($this->lab, ['birth_date' => '1985-03-01', 'gender' => 'male']);
    $this->actingAs($this->lab->admin);
    app(TenantContext::class)->set($this->lab->id);
    $this->session = AudiologySession::create(['patient_id' => $this->patient->id, 'session_datetime' => '2026-12-15 19:00']);
    $this->test = fn (string $type, string $ear, array $payload, string $at = '2026-12-15 19:56') => DeviceTest::create([
        'device_test_id' => (string) Str::uuid(), 'type' => $type, 'ear' => $ear, 'tested_at' => $at, 'payload_json' => $payload,
        'patient_id' => $this->patient->id, 'audiology_session_id' => $this->session->id, 'filed_by' => 'user', 'filed_at' => now(),
    ]);
    $this->lines = fn () => collect((new WrittenReport(ReportContext::forSession($this->session->fresh())))->lines())->map(fn ($l) => $l['review'] ?? $l['text'])->all();
    $this->pages = fn () => collect(ClinicalReport::layout(ReportContext::forSession($this->session->fresh()), 'letterhead')['pages'])->flatMap(fn ($p) => array_column($p['blocks'], 'type'))->unique()->values()->all();
    $this->screen = fn (string $name) => Volt::test("suite.{$name}", ['session' => $this->session]);
});

it('shows the Sentiero first and keeps the forms for entry by hand', function () {
    Volt::test('suite.modules', ['session' => $this->session, 'group' => 'abr'])->assertSet('module', 'abris')->assertDontSee('ABR from the Sentiero');

    ($this->test)('abr', 'right', abrPayload([80 => 'user']));
    ($this->test)('teoae', 'left', teoaePayload(13175));

    Volt::test('suite.modules', ['session' => $this->session, 'group' => 'abr'])->assertSet('module', 'sentiero')->assertSee('ABR from the Sentiero')->assertSee('ABR by hand')
        ->call('choose', 'abris')->assertSee('Automated ABR screening');
    Volt::test('suite.modules', ['session' => $this->session, 'group' => 'oae'])->assertSee('TEOAE from the Sentiero')->assertSee('DPOAE by hand');
});

it('moves, adds and removes marks without touching the measurement', function () {
    $test = ($this->test)('abr', 'right', abrPayload([80 => 'user', 60 => null]));
    $measured = $test->payload_json;
    $reading = fn () => DeviceResults::forSession($this->session->fresh())->abr()['right'];

    // Peak 300 nV, dip -100 nV: 0.4 µV
    expect($reading()->trace(0)->waveText('V'))->toBe('6.00 / 0.400');

    $screen = ($this->screen)('abr')->call('mark', $test->id, 0, 'V', 6.27)->call('mark', $test->id, 0, 'III', 4.0)->call('addMark', $test->id, 1, 'V');
    expect($reading()->trace(0)->ms('V'))->toBe(6.25) // on a measured sample
        ->and($reading()->trace(0)->between('III', 'V'))->toBe(2.25)
        ->and($reading()->trace(1)->status)->toBe('seen')
        ->and($reading()->trace(1)->ms('V'))->toEqualWithDelta(6.0, 0.07) // the peak inside the expected time
        ->and($test->fresh()->payload_json)->toEqual($measured);

    $screen->call('mark', $test->id, 0, 'V', null);
    expect($reading()->trace(0)->ms('V'))->toBeNull()->and($reading()->trace(0)->status)->toBeNull();

    $screen->call('resetMarks', $test->id);
    expect($reading()->trace(0)->ms('V'))->toBe(6.0)->and($reading()->trace(1)->marks)->toBe([])->and($test->fresh()->review_json)->toBeNull();

    $screen->call('mark', $test->id, 0, 'VII', 5.0)->assertStatus(400);
    ($this->screen)('abr')->call('mark', $test->id, 9, 'V', 5.0)->assertStatus(404);
});

it('counts a suggested wave V only after someone looked at it', function () {
    $test = ($this->test)('abr', 'right', abrPayload([80 => 'device']));

    expect(($this->lines)()['bera_result'])->toContain("isn't marked yet for the Right ear");
    ($this->screen)('abr')->assertSee('V?')->call('status', $test->id, 0, 'seen');
    expect(($this->lines)()['bera_result'])->toBe('Wave V was evoked till intensity of 80dBnHL in Right ear.');

    ($this->screen)('abr')->call('status', $test->id, 0, 'none');
    expect(($this->lines)()['bera_result'])->toBe('No response was seen up to 80dBnHL in Right ear.');
});

it('keeps a doubtful wave doubtful when it is only moved', function () {
    $test = ($this->test)('abr', 'left', abrPayload([80 => 'user']));
    ($this->screen)('abr')->call('status', $test->id, 0, 'doubtful')->call('mark', $test->id, 0, 'V', 6.5);
    expect(($this->lines)()['bera_result'])->toBe('Wave V was doubtful at 80dBnHL in Left ear.');

    ($this->screen)('abr')->call('mark', $test->id, 0, 'V', null)->call('mark', $test->id, 0, 'V', 6.5);
    expect(($this->lines)()['bera_result'])->toContain('was evoked till intensity of 80dBnHL');
});

it('writes page 1 like the clinic does', function () {
    ($this->test)('abr', 'right', abrPayload([95 => 'user', 90 => 'user', 80 => null]));
    $left = ($this->test)('abr', 'left', abrPayload([95 => 'user', 85 => 'user', 80 => 'user', 70 => null]), '2026-12-15 20:03');
    ($this->test)('teoae', 'right', teoaePayload(13175));
    ($this->test)('teoae', 'left', teoaePayload(13175));
    DiagnosticModuleData::create(['audiology_session_id' => $this->session->id, 'module_key' => 'otoscopy', 'payload_json' => ['right_apr' => 'present', 'left_apr' => 'present']]);
    ($this->screen)('abr')->call('status', $left->id, 2, 'doubtful')->call('stimulus', $left->id, 'chirp');

    $lines = ($this->lines)();
    expect($lines['tests_done'])->toBe('Clinical Examinations, Brain Evoked Response Audiometry and Otoacoustic Emissions (OAEs) done for hearing evaluation.')
        ->and($lines['apr_right'])->toBe('Present')
        ->and($lines['bera_method'])->toBe('Alternating bipolar Chirp stimulus was presented at the rate of 20.1 sweeps per second, with 15ms time window in both ears separately.')
        ->and($lines['bera_result'])->toBe('Wave V was evoked till intensity of 90dBnHL in Right ear and response was seen till intensity of 85dBnHL (doubtful at 80dBnHL) in Left ear.')
        ->and($lines['oae_right'])->toBe('PASS')
        ->and($lines['oae_meaning'])->toBe('“PASS” hearing screening indicates that his hearing threshold levels are better than 35dBnHL.')
        ->and(($this->pages)())->toContain('abr_curves', 'abr_tables', 'teoae_curves');

    $html = $this->get(route('lab.reports.preview', [$this->session, 'template' => 'clinical']))->assertOk()->getContent();
    expect($html)->toContain('AUDITORY BRAINSTEM RESPONSE', '6.00 / 0.400', '4.9 kΩ', '1800/0', '41 nV', 'Auropalpebral Reflexes', 'class="r-note"', 'Dashed boxes: normal range, adult');
});

it('leaves out the reflex row until it was tested', function () {
    DiagnosticModuleData::create(['audiology_session_id' => $this->session->id, 'module_key' => 'otoscopy', 'payload_json' => ['right_apr' => 'not_tested', 'left_apr' => 'not_tested']]);
    expect(($this->lines)())->not->toHaveKey('apr_right');
});

it('fills in only a Pass and asks for every other OAE result', function () {
    ($this->test)('teoae', 'right', teoaePayload(13175));
    $left = ($this->test)('teoae', 'left', teoaePayload(30583));

    expect(($this->lines)()['oae_left'])->toContain('Choose the result on the OAE tab');
    ($this->screen)('oae')->assertSee('The Sentiero says Refer. Please confirm.')->call('result', $left->id, 'refer')->assertDontSee('Please confirm');

    expect(($this->lines)()['oae_left'])->toBe('REFER')
        ->and(($this->lines)()['oae_meaning'])->toStartWith('“PASS” hearing screening in Right ear indicates that his');
    ($this->screen)('oae')->call('result', $left->id, 'maybe')->assertStatus(400);
});

it('prints the latest test of an ear unless another one is picked', function () {
    $first = ($this->test)('teoae', 'right', teoaePayload(13175), '2026-12-15 10:00');
    $second = ($this->test)('teoae', 'right', teoaePayload(30583), '2026-12-15 11:00');
    $printed = fn () => DeviceResults::forSession($this->session->fresh())->printed('oae', 'right')?->id;
    expect($printed())->toBe($second->id);

    ($this->screen)('oae')->call('choose', 'right', (string) $first->id);
    expect($printed())->toBe($first->id);

    ($this->screen)('oae')->call('choose', 'right', '');
    expect($printed())->toBeNull()->and(($this->pages)())->not->toContain('teoae_curves')->and(($this->lines)())->not->toHaveKey('oae_right');

    ($this->screen)('oae')->call('choose', 'right', (string) $second->id);
    $third = ($this->test)('teoae', 'right', teoaePayload(13175), '2026-12-15 12:00');
    expect($printed())->toBe($third->id); // a newer test takes over
});

it('remembers Click or Chirp for the next tests, not for earlier ones', function () {
    $early = ($this->test)('abr', 'left', abrPayload([80 => 'user'], ['stimulus' => 105]), '2026-12-15 09:00');
    $now = ($this->test)('abr', 'right', abrPayload([80 => 'user'], ['stimulus' => 105]), '2026-12-15 10:00');
    ($this->screen)('abr')->assertSee('Choose…')->call('stimulus', $now->id, 'click');
    $next = ($this->test)('abr', 'right', abrPayload([80 => 'user'], ['stimulus' => 105]), '2026-12-15 11:00');

    $results = DeviceResults::forSession($this->session->fresh(), $this->lab->fresh());
    expect($results->reading($next)->stimulus())->toBe('click')->and($results->reading($early)->stimulus())->toBeNull();
});

it('shows a new Click or Chirp choice on the other ear at once', function () {
    $right = ($this->test)('abr', 'right', abrPayload([80 => 'user'], ['stimulus' => 105]), '2026-12-15 10:00');
    ($this->test)('abr', 'left', abrPayload([80 => 'user'], ['stimulus' => 105]), '2026-12-15 10:05');
    ($this->screen)('abr')->assertSee('Choose…')->call('stimulus', $right->id, 'click')->assertDontSee('Choose…');
});

it('shows the curves in the patient portal, but no other session\'s', function () {
    $customer = $this->createCustomer($this->lab, ['birth_date' => '1990-01-01', 'gender' => 'female']);
    $patient = App\Models\Patient::where('user_id', $customer->id)->firstOrFail();
    $test = ($this->test)('teoae', 'right', teoaePayload(13175));
    $this->actingAs($customer);
    $this->get(route('portal.results', $this->session))->assertDontSee('Otoacoustic emissions (OAE)');

    $own = AudiologySession::create(['patient_id' => $patient->id, 'session_datetime' => '2026-12-15 19:00', 'status' => App\Enums\SessionStatus::Final]);
    $test->update(['patient_id' => $patient->id, 'audiology_session_id' => $own->id]);
    $this->get(route('portal.results', $own))->assertOk()->assertSee('Otoacoustic emissions (OAE)')->assertSee('Right ear: Pass');
});

it('does not enlarge noise until it looks like a response', function () {
    $tall = function (int $factor) {
        $payload = abrPayload([80 => null]);
        $payload['abr']['traces'][0]['samples'] = array_map(fn ($v) => (int) ($v * $factor / 20), curveSamples());
        $svg = (new App\Charts\AbrChart(new App\DeviceTests\AbrReading(($this->test)('abr', 'right', $payload))))->render();
        preg_match_all('/<(?:path|polyline)[^>]*clip-path[^>]*>/', $svg, $m);
        preg_match_all('/[\d.]+[ ,]([\d.]+)/', preg_replace('/.*(?: d|points)="([^"]*)".*/', '$1', $m[0][0] ?? ''), $xy);

        return max($xy[1]) - min($xy[1]);
    };

    expect($tall(20))->toBeGreaterThan(80)->and($tall(2))->toBeLessThan(40); // 400 nV and 40 nV
});

it('draws and prints only the ticked curves', function () {
    $test = ($this->test)('abr', 'right', abrPayload([90 => 'user', 60 => 'user']));
    ($this->screen)('abr')->call('show', $test->id, 1, false);
    expect(($this->lines)()['bera_result'])->toContain('till intensity of 90dBnHL');

    ($this->screen)('abr')->call('show', $test->id, 0, false)->assertSee('All curves are switched off');
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'clinical']))->assertOk();
});

it('draws one curve taller, says so, and leaves the others and the numbers alone', function () {
    $test = ($this->test)('abr', 'right', abrPayload([90 => 'user', 60 => 'user', 30 => null]));
    $draw = function (array $options = []) use ($test) {
        $svg = (new App\Charts\AbrChart(new App\DeviceTests\AbrReading($test->fresh()), $options))->render();
        preg_match_all('/<polyline clip-path[^>]* points="([^"]*)"/', $svg, $m);
        $heights = array_map(function ($points) {
            $y = array_map(fn ($p) => (float) explode(',', $p)[1], explode(' ', $points));

            return max($y) - min($y);
        }, $m[1]);

        return [$svg, $heights];
    };
    $numbers = fn () => (new App\DeviceTests\AbrReading($test->fresh()))->trace(1)->waveText('V');
    [$plain, $before] = $draw();
    $text = $numbers();
    expect($plain)->not->toContain('×');

    $screen = ($this->screen)('abr')->call('height', $test->id, 1, 1)->call('height', $test->id, 1, 1)->assertSee('×1.6');
    [$svg, $after] = $draw();
    expect(round($after[1] / $before[1], 2))->toBe(1.6)->and($after[0])->toBe($before[0])->and($after[2])->toBe($before[2])
        ->and($svg)->toContain('>×1.6</text>')->and($numbers())->toBe($text);
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'clinical']))->assertOk()->assertSee('>×1.6</text>', false);

    // Together with the height of all curves the two multiply.
    $screen->call('zoom', $test->id, 1);
    expect(round($draw()[1][1] / $before[1], 1))->toBe(2.0)->and(round($draw()[1][0] / $before[0], 2))->toBe(1.25);

    $screen->call('zoom', $test->id, -1)->call('height', $test->id, 1, 0);
    expect($draw()[0])->toBe($plain);
});

it('stops at the tallest and the lowest height and keeps every mark in the drawing', function () {
    $test = ($this->test)('abr', 'right', abrPayload([90 => 'user', 60 => 'user']));
    $review = app(App\DeviceTests\DeviceTestReview::class);
    foreach (range(1, 12) as $step) {
        $review->height($test, 0, 1);
        $review->height($test, 1, -1);
        $review->zoom($test, 1);
    }
    $reading = new App\DeviceTests\AbrReading($test->fresh());
    expect($reading->trace(0)->stretch)->toBe(4.0)->and($reading->trace(1)->stretch)->toBe(0.5);

    preg_match_all('/<g transform="translate\(([\d.]+) (-?[\d.]+)\)"/', (new App\Charts\AbrChart($reading, ['interactive' => true]))->render(), $marks);
    expect($marks[2])->toHaveCount(2)->and((float) min($marks[2]))->toBeGreaterThanOrEqual(27);
});

it('prints the quick ABR as Pass or Refer', function () {
    ($this->test)('quick_abr', 'right', abrPayload([35 => null], ['result_code' => 13175]));
    expect(($this->lines)()['bera_right'])->toBe('PASS at 35dBnHL (QuickABR)')
        ->and(($this->lines)())->not->toHaveKey('bera_result')
        ->and(($this->pages)())->toContain('abr_curves')->not->toContain('abr_tables');
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'clinical']))->assertOk();
});

it('forgets the review when the test is taken away from the client', function () {
    $test = ($this->test)('abr', 'right', abrPayload([80 => 'user']));
    ($this->screen)('abr')->call('status', $test->id, 0, 'doubtful');
    expect($test->fresh()->review_json)->not->toBeNull();

    app(DeviceTestInbox::class)->putBack($test->fresh());
    expect($test->fresh()->review_json)->toBeNull()->and($test->fresh()->payload_json)->not->toBeNull();
});

it('refuses tests of another session or lab', function () {
    $test = ($this->test)('abr', 'right', abrPayload([80 => 'user']));
    $elsewhere = AudiologySession::create(['patient_id' => $this->patient->id, 'session_datetime' => '2026-12-16 10:00']);
    Volt::test('suite.abr', ['session' => $elsewhere])->call('mark', $test->id, 0, 'V', 5.0)->assertStatus(404);

    $other = $this->createLab();
    app(TenantContext::class)->set($other->id);
    $this->actingAs($other->admin);
    Volt::test('suite.abr', ['session' => $this->session])->assertForbidden();
    expect(DeviceTest::withoutGlobalScopes()->find($test->id)->review_json)->toBeNull();
});
