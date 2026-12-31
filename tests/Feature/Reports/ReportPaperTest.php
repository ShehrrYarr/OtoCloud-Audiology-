<?php

use App\Charts\AudiogramChart;
use App\Charts\Ink;
use App\Charts\TympanogramChart;
use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\AuditLog;
use App\Models\TympanometryRecord;
use App\Reports\ClinicalReport;
use App\Reports\Layout;
use App\Reports\ReportContext;
use Livewire\Volt\Volt;

/*
 * How reports come out of the printer: white graphs in colour or black, the client
 * box on every test page, and where the content starts and ends on the paper.
 */
beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'ACB']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab, ['first_name' => 'Sample', 'last_name' => 'Patient', 'person_id' => '01012601', 'gender' => 'male', 'birth_date' => '1997-03-01']);
    $this->session = AudiologySession::create(['patient_id' => $this->patient->id, 'session_datetime' => '2026-12-17 16:30:00']);
    foreach (['right', 'left'] as $ear) {
        AudiogramPoint::create(['audiology_session_id' => $this->session->id, 'ear' => $ear, 'conduction' => 'air', 'frequency_hz' => 1000, 'db_hl' => 30]);
        TympanometryRecord::create(['audiology_session_id' => $this->session->id, 'patient_id' => $this->patient->id, 'ear' => $ear, 'probe_hz' => 226,
            'volume_ml' => 1.69, 'pressure_dapa' => -4, 'compliance_ml' => 0.66, 'gradient_dapa' => 54, 'recorded_at' => now()]);
    }
    $this->preview = fn (array $query = []) => $this->get(route('lab.reports.preview', [$this->session, 'template' => 'clinical', ...$query]))->assertOk()->getContent();
    $this->ink = function (string $ink) {
        $settings = $this->lab->fresh()->settings_json ?? [];
        data_set($settings, 'reports.ink', $ink);
        $this->lab->fresh()->update(['settings_json' => $settings]);
        auth()->user()->unsetRelation('lab');
    };
    $this->saved = fn (string $key) => $this->lab->fresh()->setting("reports.{$key}");
});

/** Colours of every line and area in the graphs of a page. */
function graphColours(string $html): array
{
    preg_match_all('/<svg.*?<\/svg>/s', $html, $graphs);
    preg_match_all('/\b(?:stroke|fill)="(#[0-9a-f]{3,6})"/i', implode('', $graphs[0]), $m);

    return array_values(array_unique(array_map('strtolower', $m[1])));
}

it('draws graphs on white, without any shading', function (string $ink) {
    ($this->ink)($ink);
    $html = ($this->preview)();

    expect($html)->toContain('PURE TONE AUDIOGRAM', 'Tymp 226 Hz Right', 'r-frame">')
        ->not->toContain('linearGradient')
        ->not->toContain('-bg)');
})->with(['colour', 'black']);

it('prints solid black when the clinic has no colour printer', function () {
    expect(count(graphColours(($this->preview)())))->toBeGreaterThan(3);

    ($this->ink)('black');
    $html = ($this->preview)();
    expect(array_diff(graphColours($html), ['#000', '#000000', '#fff', '#ffffff']))->toBe([])
        ->and($html)->toContain('is-black');
});

it('keeps the shading on the screen', function () {
    expect((new AudiogramChart('right', collect()))->render())->toContain('linearGradient')
        ->and((new AudiogramChart('right', collect(), ['ink' => Ink::Colour]))->render())->not->toContain('linearGradient')
        ->and((new TympanogramChart('right', null, ['ink' => Ink::Black]))->render())->not->toContain('linearGradient');
});

it('fills the frame with the tympanogram on paper, on the scale of the screen', function () {
    $wide = new TympanogramChart('right', null, ['ink' => Ink::Black, 'aspect' => 1.34]);
    $width = $wide->x(TympanogramChart::MAX_P) - $wide->x(TympanogramChart::MIN_P);
    expect($width / (430 * 1.34))->toBeGreaterThan(0.9)
        ->and($wide->render())->toContain('viewBox="0 0 576.2 430"', '-600', '300 daPa')
        // Neither squeezed nor stretched flat in odd places of a report template.
        ->and((new TympanogramChart('right', null, ['ink' => Ink::Black, 'aspect' => 9]))->render())->toContain('viewBox="0 0 720 430"')
        ->and((new TympanogramChart('right', null, ['ink' => Ink::Black]))->render())->toContain('viewBox="0 0 460 430"');

    // The screen, where values are entered, stays as it was.
    $screen = new TympanogramChart('right');
    expect([$screen->x(0), $screen->y(0)])->toEqual([268.0, 347.33]);

    expect(($this->preview)())->toContain('<div class="r-last">Type: <b>A</b></div>');
});

it('chooses colour or black and white in Lab settings', function () {
    Volt::test('pages.lab.settings')->assertSet('ink', 'colour')->set('ink', 'black')->call('save')->assertHasNoErrors();
    expect(($this->saved)('ink'))->toBe('black');

    Volt::test('pages.lab.settings')->assertSet('ink', 'black')->set('ink', 'sepia')->call('save')->assertHasErrors('ink');
});

it('puts the client box on every test page and leaves page 1 as it was', function () {
    $pages = ClinicalReport::layout(ReportContext::forSession($this->session->fresh()), 'letterhead')['pages'];

    expect($pages)->toHaveCount(3);
    foreach ($pages as $i => $page) {
        $box = collect($page['blocks'])->firstWhere('type', 'client');
        expect($box !== null)->toBe($i > 0);
        if ($box) {
            expect($box['options']['style'])->toBe('box')->and($box['y'])->toEqual(ClinicalReport::LETTERHEAD_TOP);
        }
    }
    $html = ($this->preview)();
    expect(substr_count($html, 'r-client-box'))->toBeGreaterThanOrEqual(2)
        ->and($html)->toContain('Person ID', 'First name', 'Last name', 'Gender')
        // The tympanogram's values are text under the curve, like on the clinic's own report.
        ->toContain('Volume:', '1.69 ml', '-4 daPa', '0.66 ml', '54 daPa', 'Type:');
});

it('saves where the content starts and ends, for each paper apart', function () {
    $this->postJson(route('lab.reports.paper'), ['paper' => 'plain', 'top' => 20, 'bottom' => 25.4])->assertOk()->assertJson(['margins' => [20, 25.4]]);
    $this->postJson(route('lab.reports.paper'), ['paper' => 'letterhead', 'top' => 50, 'bottom' => 60])->assertOk();

    expect(ClinicalReport::margins($this->lab->fresh(), 'plain'))->toEqual([20, 25.4])
        ->and(ClinicalReport::margins($this->lab->fresh(), 'letterhead'))->toEqual([50, 60])
        ->and(($this->saved)('paper'))->toBe('letterhead')
        ->and(AuditLog::where('action', 'lab.report_margins')->count())->toBe(2);

    $first = collect(ClinicalReport::layout(ReportContext::forSession($this->session->fresh()), 'plain')['pages'][1]['blocks'])->min('y');
    expect($first)->toEqual(20);
});

it('tries out a start and end without saving it', function () {
    $html = ($this->preview)(['paper' => 'plain', 'top' => 33, 'bottom' => 30]);

    expect($html)->toContain('top=33', 'bottom=30')
        ->and(($this->saved)('plain_top'))->toBeNull();
});

it('always leaves room for the content', function () {
    [$top, $bottom] = ClinicalReport::fitMargins($this->lab, 500, 500);
    expect($top)->toBeLessThanOrEqual(ClinicalReport::MARGIN_RANGE['top'][1])
        ->and(Layout::size('portrait', ClinicalReport::size($this->lab))[1])->toBeGreaterThanOrEqual($top + $bottom + ClinicalReport::MIN_CONTENT)
        ->and(ClinicalReport::fitMargins($this->lab, -40, -40))->toEqual([ClinicalReport::MARGIN_RANGE['top'][0], ClinicalReport::MARGIN_RANGE['bottom'][0]]);

    $this->postJson(route('lab.reports.paper'), ['paper' => 'plain', 'top' => 'x', 'bottom' => 5])->assertUnprocessable();
    $this->postJson(route('lab.reports.paper'), ['paper' => 'plain', 'top' => 20])->assertUnprocessable();
    $this->postJson(route('lab.reports.paper'), ['paper' => 'napkin'])->assertUnprocessable();
});

it('starts with the paper used last', function () {
    expect(ClinicalReport::paper(null, $this->lab->fresh()))->toBe('letterhead');
    $this->postJson(route('lab.reports.paper'), ['paper' => 'plain'])->assertOk();

    expect(ClinicalReport::paper(null, $this->lab->fresh()))->toBe('plain')
        ->and(($this->saved)('plain_top'))->toBeNull();
    Volt::test('pages.lab.reports')->assertSet('paper', 'plain')->set('paper', 'letterhead');
    expect(($this->saved)('paper'))->toBe('letterhead');
});

it('keeps other clinics and patients out of it', function () {
    $other = $this->createLab(['code' => 'OTH']);
    $this->actingAs($this->adminOf($other))->postJson(route('lab.reports.paper'), ['paper' => 'plain', 'top' => 40, 'bottom' => 40])->assertOk();
    expect(($this->saved)('plain_top'))->toBeNull()
        ->and($other->fresh()->setting('reports.plain_top'))->toEqual(40);

    $this->actingAs($this->createCustomer($this->lab))->postJson(route('lab.reports.paper'), ['paper' => 'plain'])->assertForbidden();
});
