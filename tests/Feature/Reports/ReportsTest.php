<?php

use App\Models\AudiologySession;
use App\Models\ReportTemplate;
use App\Reports\BlockCatalog;
use App\Reports\BlockRenderer;
use App\Reports\BuiltInTemplates;
use App\Reports\Pdf\PdfRenderer;
use App\Reports\ReportContext;
use App\Support\Demo\SampleClinicData;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Audiology Center Bahawalpur']);
    $this->admin = $this->adminOf($this->lab);
    $this->actingAs($this->admin);
    $this->patient = $this->createPatient($this->lab, ['first_name' => 'Aswad', 'last_name' => 'Fatima', 'person_id' => '04121701']);
    $this->session = app(SampleClinicData::class)->addSession($this->patient, 'aswad', now()->subDay(), 'ADM');
});

function fakePdf(?Throwable $fail = null): void
{
    app()->bind(PdfRenderer::class, fn () => new class($fail) implements PdfRenderer
    {
        public function __construct(private ?Throwable $fail) {}

        public function render(string $html, string $orientation = 'portrait', string $size = 'a4'): string
        {
            if ($this->fail) {
                throw $this->fail;
            }

            return '%PDF-fake '.strlen($html);
        }
    });
}

it('renders every block type with data and as an empty design placeholder', function (string $type) {
    $renderer = app(BlockRenderer::class);
    $block = ['id' => 'b1', 'type' => $type, 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 50, 'options' => []];

    $html = $renderer->render($block, ReportContext::forSession($this->session->fresh()));
    $blank = ReportContext::blank($this->lab);
    $blank->design = true;

    expect($html)->toBeString()
        ->and($renderer->render($block, $blank))->not->toBe('');
})->with(fn () => array_keys(BlockCatalog::all()));

it('prints every built-in template for a session', function (string $key) {
    $this->get(route('lab.reports.preview', [$this->session, 'template' => $key, 'paper' => 'full']))
        ->assertOk()
        ->assertSee('Audiology Center Bahawalpur')
        ->assertSee('04121701')
        ->assertSee(BuiltInTemplates::all()[$key]['name']);
})->with(fn () => array_keys(BuiltInTemplates::all()));

it('shows the audiogram, PTA and findings on the audiogram report', function () {
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'audiogram']))
        ->assertSee('PURE TONE AUDIOGRAM')
        ->assertSee('Right/FF1')
        ->assertSee('Left/FF2')
        ->assertSee('34 dB HL', false)
        ->assertSee('Mild conductive hearing loss, both ears.');
});

it('hides extended tests that were not performed', function () {
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'full']))
        ->assertSee('DPOAE')
        ->assertSee('Speech table')
        ->assertDontSee('QuickSIN')
        ->assertDontSee('Real-ear');
});

it('falls back to the default template for an unknown key', function () {
    $this->get(route('lab.reports.preview', [$this->session, 'template' => 'nope']))->assertOk()->assertSee('PURE TONE AUDIOGRAM');
});

it('downloads the report as a PDF and logs it', function () {
    fakePdf();

    $this->get(route('lab.reports.pdf', [$this->session, 'template' => 'combined']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="04121701-fatima-'.$this->session->session_datetime->format('Y-m-d').'-combine-pta-tymp.pdf"');

    $this->assertDatabaseHas('audit_logs', ['action' => 'report.pdf']);
});

it('explains when the PDF service is down', function () {
    fakePdf(new RuntimeException('Chrome not found'));

    $this->get(route('lab.reports.pdf', [$this->session]))->assertStatus(503)->assertSee('print preview')
        // downloads.js opens this instead of asking the failing PDF service again
        ->assertHeader('X-Report-Preview', route('lab.reports.preview', [$this->session, 'template' => 'clinical', 'paper' => 'letterhead']));
});

it('embeds images in the PDF instead of linking them', function () {
    Illuminate\Support\Facades\Storage::fake('lab_files');
    Illuminate\Support\Facades\Storage::disk('lab_files')->put('labs/'.$this->lab->id.'/branding/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    $this->lab->update(['logo_path' => 'labs/'.$this->lab->id.'/branding/logo.png']);

    $html = app(App\Reports\ReportBuilder::class)->html($this->session->fresh(), app(App\Reports\TemplateRepository::class)->find($this->lab->fresh(), 'audiogram'), forPdf: true);

    expect($html)->toContain('data:image/png;base64,')->not->toContain('/storage/labs/');
});

it('keeps other labs\' sessions and customers out of reports', function () {
    $other = $this->createLab(['code' => 'LHC']);
    $this->actingAs($this->adminOf($other));
    $this->get(route('lab.reports.preview', [$this->session]))->assertNotFound();
    $this->get(route('lab.reports.pdf', [$this->session]))->assertNotFound();

    $this->actingAs($this->createCustomer($this->lab));
    $this->get(route('lab.reports.preview', [$this->session]))->assertForbidden();
});

it('walks through the print wizard', function () {
    Volt::test('pages.lab.reports')
        ->call('chooseClient', $this->patient->id)
        ->assertSet('sessionId', $this->session->id)
        ->assertSee('AUD')
        ->assertSee('IMP')
        ->call('chooseTemplate', 'tympanogram')
        ->assertSee(route('lab.reports.preview', [$this->session, 'template' => 'tympanogram']), false)
        ->assertSee(route('lab.reports.pdf', [$this->session, 'template' => 'tympanogram']), false);
});

it('saves a built-in template as a lab copy, then updates it', function () {
    $layout = BuiltInTemplates::all()['audiogram']['layout'];
    $layout['pages'][0]['blocks'][] = ['id' => 'x1', 'type' => 'text', 'x' => 10, 'y' => 280, 'w' => 80, 'h' => 8, 'options' => ['text' => 'Thank you']];
    $layout['pages'][0]['blocks'][] = ['id' => 'x2', 'type' => 'not-a-block'];

    $component = Volt::test('pages.lab.report-designer', ['templateKey' => 'audiogram']);
    $result = $component->call('save', $layout, 'Clinic audiogram', '', false)->assertHasNoErrors()->effects['returns'][0];

    $template = ReportTemplate::sole();
    expect($result)->toMatchArray(['key' => (string) $template->id, 'navigate' => true])
        ->and($template->lab_id)->toBe($this->lab->id)
        ->and(collect($template->layout_json['pages'][0]['blocks'])->pluck('type'))->toContain('text')->not->toContain('not-a-block');

    Volt::test('pages.lab.report-designer', ['templateKey' => (string) $template->id])
        ->call('save', $template->layout_json, 'Renamed', 'For adults', false)
        ->assertHasNoErrors();

    expect($template->fresh())->name->toBe('Renamed')->description->toBe('For adults')
        ->and(ReportTemplate::count())->toBe(1);

    $this->get(route('lab.reports.preview', [$this->session, 'template' => $template->id]))->assertSee('Thank you');
});

it('requires a template name', function () {
    Volt::test('pages.lab.report-designer')->call('save', ['pages' => [['blocks' => []]]], '  ', '', false)->assertHasErrors('name');
});

it('renders blocks for the designer canvas', function () {
    $html = Volt::test('pages.lab.report-designer', ['previewSessionId' => $this->session->id])
        ->call('renderBlocks', [['id' => 'abc', 'type' => 'pta', 'x' => 0, 'y' => 0, 'w' => 190, 'h' => 8, 'options' => []]], 0, 1)
        ->effects['returns'][0];

    expect($html)->toHaveKey('abc')->and($html['abc'])->toContain('34 dB HL — Mild');
});

it('grades PTA blocks with the lab default or the block\'s own scale', function () {
    $render = fn (array $options) => Volt::test('pages.lab.report-designer', ['previewSessionId' => $this->session->id])
        ->call('renderBlocks', [['id' => 'p', 'type' => 'pta', 'x' => 0, 'y' => 0, 'w' => 190, 'h' => 8, 'options' => $options]], 0, 1)
        ->effects['returns'][0]['p'];

    expect($render(['scale' => 'who']))->toContain('33.8 dB HL — Mild (WHO)')
        ->and($render(['scale' => 'bsa']))->toContain('34 dB HL — Mild (BSA)')
        ->and($render(['scale' => 'asha']))->toContain('33.8 dB HL — Mild (ASHA)');

    $this->lab->update(['settings_json' => ['audiogram' => ['hearing_scale' => 'who']]]);
    expect($render([]))->toContain('(WHO)');
});

it('duplicates, favourites, defaults and deletes templates', function () {
    $designer = Volt::test('pages.lab.report-designer')->call('duplicate', 'combined');
    $copy = ReportTemplate::sole();
    expect($copy->name)->toBe('Copy of Combine PTA & Tymp');

    $designer->call('toggleFavourite', 'tympanogram')->call('toggleFavourite', (string) $copy->id)->call('setDefault', (string) $copy->id);
    expect($this->lab->fresh()->setting('reports.favourites'))->toBe(['tympanogram'])
        ->and($copy->fresh()->is_favourite)->toBeTrue()
        ->and($this->lab->fresh()->setting('reports.default_template'))->toBe((string) $copy->id);

    Volt::test('pages.lab.report-designer', ['templateKey' => (string) $copy->id])->call('deleteTemplate', (string) $copy->id);
    expect(ReportTemplate::count())->toBe(0)
        ->and($this->lab->fresh()->setting('reports.default_template'))->toBe('clinical');
});

it('cannot open or delete another lab\'s template', function () {
    $other = $this->createLab(['code' => 'LHC']);
    $foreign = app(App\Tenancy\TenantContext::class)->run($other->id, fn () => ReportTemplate::create(['name' => 'Secret layout', 'layout_json' => App\Reports\Layout::blank()]));

    Volt::test('pages.lab.report-designer', ['templateKey' => (string) $foreign->id])
        ->assertSet('templateKey', 'audiogram')
        ->assertDontSee('Secret layout');

    expect(fn () => Volt::test('pages.lab.report-designer')->call('deleteTemplate', (string) $foreign->id))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->get(route('lab.reports.preview', [$this->session, 'template' => $foreign->id]))->assertDontSee('Secret layout');
});

it('uploads pictures for image blocks into the lab\'s report assets', function () {
    Illuminate\Support\Facades\Storage::fake('lab_files');

    Volt::test('pages.lab.report-designer')
        ->set('upload', Illuminate\Http\UploadedFile::fake()->image('banner.png'))
        ->assertDispatched('designer-image', fn ($event, $params) => str_starts_with($params['path'], 'labs/'.$this->lab->id.'/report-assets/'));
});

it('prints the normal tympanometric ranges on tympanometry reports only', function () {
    $renderer = app(BlockRenderer::class);
    $html = fn (string $key) => collect(BuiltInTemplates::all()[$key]['layout']['pages'])
        ->map(fn ($page) => $renderer->page($page, ReportContext::forSession($this->session->fresh())))->implode('');

    foreach (['tympanogram', 'combined', 'full'] as $key) {
        expect($html($key))->toContain('Normal Tympanometric Ranges', 'Children (0-7y)', 'Adults (7y+)', '+50 to -150 daPa', '0.6 to 2 ml',
            'Reference: British Society of Audiology')->not->toContain('audiologycentrebwp');
    }
    expect($html('audiogram'))->not->toContain('Normal Tympanometric Ranges');

    // No 226 Hz tympanogram in the session: nothing to compare with, so no table.
    $this->session->tympanometryRecords()->delete();
    expect($html('full'))->not->toContain('Normal Tympanometric Ranges');
});

it('keeps blocks of the built-in templates on the page and off each other', function (string $key) {
    foreach (BuiltInTemplates::all()[$key]['layout']['pages'] as $page) {
        foreach ($page['blocks'] as $i => $a) {
            expect($a['x'] + $a['w'])->toBeLessThanOrEqual(210)->and($a['y'] + $a['h'])->toBeLessThanOrEqual(297);
            foreach (array_slice($page['blocks'], $i + 1) as $b) {
                $overlap = $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
                expect($overlap)->toBeFalse("{$key}: {$a['id']} overlaps {$b['id']}");
            }
        }
    }
})->with(['tympanogram', 'combined', 'full']);
