<?php

use App\Models\AuditLog;
use App\Models\ReportTemplate;
use App\Offline\Merger;
use App\Reports\BuiltInTemplates;
use App\Reports\ClinicalReport;
use App\Reports\Frame\Designs;
use App\Reports\Frame\Frame;
use App\Reports\Frame\Renderer;
use App\Reports\Layout;
use App\Reports\ReportContext;
use App\Support\Demo\SampleClinicData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('lab_files');
    $this->lab = $this->createLab(['code' => 'HLC', 'name' => 'Test Hearing Clinic']);
    $this->lab->update(['phone' => '062-2881234']);
    $this->actingAs($this->adminOf($this->lab));
    $this->patient = $this->createPatient($this->lab, ['first_name' => 'Aswad']);
    $this->session = app(SampleClinicData::class)->addSession($this->patient, 'aswad', now()->subDay(), 'ADM');
});

/** A design with one item in the header. */
function design(array $item, float $header = 30, float $footer = 20): array
{
    return ['w' => 215.9, 'header' => ['h' => $header, 'items' => [['x' => 10, 'y' => 5, 'w' => 60, 'h' => 8, ...$item]]], 'footer' => ['h' => $footer, 'items' => []]];
}

function words(string $text, array $look = []): array
{
    return ['type' => 'text', 'font' => 'arial', 'size' => 10, 'paras' => [['align' => 'left', 'runs' => [['t' => $text, ...$look]]]]];
}

function printed(App\Models\Lab $lab, array $frame): string
{
    return Renderer::page(Frame::normalize($frame, $lab->id), ReportContext::blank($lab->fresh()), 215.9);
}

it('opens with what prints today, and changes nothing until it is saved', function () {
    $this->get(route('lab.header-footer'))->assertOk()->assertSee('frameDesigner(', false)->assertSee('Ready designs')->assertSee('Header &amp; footer', false);

    expect($this->lab->fresh()->setting(Frame::SETTING))->toBeNull()
        ->and(Frame::heights($this->lab))->toBe([40.0, 49.0]);
    $this->get(route('lab.reports.preview', [$this->session, 'paper' => 'full']))->assertSee('Test Hearing Clinic')->assertSee('062-2881234');
});

it('prints the saved design on every report and on the patient list', function () {
    Volt::test('pages.lab.header-footer')->call('save', design(words('Hearing for everyone')))->assertReturned(true)->assertDispatched('toast');

    expect(ClinicalReport::margins($this->lab->fresh(), 'full'))->toBe([30.0, 20.0])
        ->and(AuditLog::where('action', 'lab.header_footer')->count())->toBe(1);
    foreach (['clinical', ...array_keys(BuiltInTemplates::all())] as $template) {
        $this->get(route('lab.reports.preview', [$this->session, 'template' => $template, 'paper' => 'full']))->assertOk()->assertSee('Hearing for everyone')->assertDontSee('062-2881234');
    }
    $this->get(route('lab.patient-list.print', ['paper' => 'full']))->assertOk()->assertSee('Hearing for everyone');

    // Pre-printed paper stays blank, and so does the whole page.
    foreach (['letterhead', 'plain'] as $paper) {
        $this->get(route('lab.reports.preview', [$this->session, 'paper' => $paper]))->assertDontSee('Hearing for everyone');
        $this->get(route('lab.patient-list.print', ['paper' => $paper]))->assertDontSee('Hearing for everyone');
    }
});

it('gives patients the design, and no other clinic', function () {
    $this->lab->update(['settings_json' => ['reports' => ['frame' => Frame::normalize(design(words('Hearing for everyone')), $this->lab->id)]]]);
    $customer = $this->createCustomer($this->lab);
    $this->session->update(['status' => 'final', 'patient_id' => App\Models\Patient::where('user_id', $customer->id)->sole()->id]);
    $this->actingAs($customer);
    $this->get(route('portal.reports.preview', $this->session))->assertOk()->assertSee('Hearing for everyone');
    $this->get(route('lab.header-footer'))->assertForbidden();

    $other = $this->createLab(['code' => 'LHC']);
    $this->actingAs($this->adminOf($other))->get(route('lab.header-footer'))->assertOk()->assertDontSee('Hearing for everyone');
});

it('keeps only what belongs in a design', function () {
    $clean = Frame::normalize([
        'w' => 'wide', 'header' => ['h' => 500, 'items' => [
            ['type' => 'script', 'x' => 1], 'text', ['type' => 'text', 'id' => '"><b>', 'x' => 'NaN', 'w' => 9999, 'paras' => 'no', 'color' => 'red;background:url(x)', 'font' => 'evil'],
            ['type' => 'image', 'src' => 'labs/999/branding/logo.png'], ['type' => 'image', 'src' => '../../.env'], ['type' => 'icon', 'icon' => '<svg>'], ['type' => 'image', 'src' => "labs/{$this->lab->id}/branding/frame-a.png", 'crop' => [0.9, 0, 0.9, 0]],
        ]], 'footer' => ['h' => 200, 'items' => array_fill(0, 200, ['type' => 'line'])],
    ], $this->lab->id);
    $items = $clean['header']['items'];

    expect($clean['header']['h'] + $clean['footer']['h'])->toBeLessThanOrEqual(Frame::MAX_TOTAL)
        ->and($items)->toHaveCount(5)->and($items[0]['id'])->toMatch('/^[a-z0-9]+$/')->and($items[0]['color'])->toBe('#1f2937')->and($items[0]['font'])->toBe('cambria')->and($items[0]['w'])->toBeLessThanOrEqual(210.0)
        ->and($items[1]['src'])->toBeNull()->and($items[2]['src'])->toBeNull()->and($items[3]['icon'])->toBe('phone')
        ->and($items[4]['src'])->toBe("labs/{$this->lab->id}/branding/frame-a.png")->and($items[4]['crop'])->toBe([0.0, 0.0, 0.0, 0.0])
        ->and($clean['footer']['items'])->toHaveCount(Frame::MAX_ITEMS)
        ->and(collect($clean['footer']['items'])->pluck('id')->unique())->toHaveCount(Frame::MAX_ITEMS)
        ->and(Frame::normalize($clean, $this->lab->id))->toBe($clean);
});

it('prints each word in its own look, and never as code', function () {
    $html = printed($this->lab, design([...words(''), 'paras' => [['align' => 'center', 'runs' => [['t' => 'Hearing '], ['t' => '<script>x</script>', 'b' => true, 's' => 18, 'c' => '#c0392b', 'f' => 'poppins']]]]]));

    expect($html)->toContain('text-align:center')->toContain('&lt;script&gt;')->not->toContain('<script>')
        ->toContain('font-weight:700')->toContain('#c0392b')->toContain('Oto Poppins');
});

it('fills in the clinic details, and leaves out lines without any', function () {
    $text = fn (string $t) => strip_tags(printed($this->lab, design(words($t))));
    $this->lab->update(['email' => null, 'settings_json' => ['reports' => ['signatory_name' => 'Dr. Invented']]]);

    expect($text('{clinic}'))->toContain('Test Hearing Clinic')
        ->and($text('Tel: {phone} · {email}'))->toContain('Tel: 062-2881234')->not->toContain('·')->not->toContain('{email}')
        ->and($text('{signatory}'))->toContain('Dr. Invented')
        ->and($text('Email: {email}'))->not->toContain('Email')
        ->and($text('{unknown}'))->toContain('{unknown}');

    $this->lab->update(['name' => '<b>Bold & Co</b>']);
    expect(printed($this->lab, design(words('{clinic}'))))->toContain('&lt;b&gt;Bold &amp; Co')->not->toContain('<b>Bold');
});

it('draws pictures, shapes, icons and QR codes, and skips what is hidden', function () {
    Storage::disk('lab_files')->put("labs/{$this->lab->id}/branding/frame-a.png", 'x');
    expect(printed($this->lab, design(['type' => 'image', 'src' => "labs/{$this->lab->id}/branding/frame-a.png", 'crop' => [0.25, 0, 0.25, 0], 'op' => 0.3, 'rot' => 90])))->toContain('<img')->toContain('width:200%')->toContain('left:-50%')->toContain('opacity:0.3')->toContain('rotate(90deg)')
        ->and(printed($this->lab, design(['type' => 'image', 'src' => 'logo'])))->not->toContain('<img')
        ->and(printed($this->lab, design(['type' => 'rect', 'fill' => '#e6f4f3', 'stroke' => '#123c69', 'radius' => 3])))->toContain('#e6f4f3')->toContain('#123c69')
        ->and(printed($this->lab, design(['type' => 'icon', 'icon' => 'phone'])))->toContain('<path')
        ->and(printed($this->lab, design(['type' => 'qr', 'value' => 'www.example.test'])))->toContain('<path')
        ->and(printed($this->lab, design([...words('Not now'), 'hidden' => true])))->not->toContain('Not now');

    // A clinic without a colour printer gets black and grey.
    $this->lab->update(['settings_json' => ['reports' => ['ink' => 'black']]]);
    expect(printed($this->lab, design([...words('Red'), 'color' => '#c0392b'])))->not->toContain('#c0392b')
        ->and(printed($this->lab, design(['type' => 'line', 'color' => '#cbd5e1'])))->toContain('solid #000000')
        ->and(printed($this->lab, design(['type' => 'line', 'color' => '#ffffff'])))->toContain('solid #ffffff');
});

it('never splits an item over two pages in the PDF', function () {
    $this->get(route('lab.reports.preview', [$this->session, 'paper' => 'full']))->assertSee('contain: size', false);
});

it('stores pictures with the clinic, syncs them to laptops and clears unused ones after a day', function () {
    $disk = Storage::disk('lab_files');
    $page = Volt::test('pages.lab.header-footer');
    $stored = $page->set('picture', UploadedFile::fake()->image('two.png', 300, 100))->call('storePicture')->assertHasNoErrors()->effects['returns'][0];
    expect($stored['path'])->toStartWith("labs/{$this->lab->id}/branding/frame-")->and($stored['ratio'])->toEqual(3)->and($disk->exists($stored['path']))->toBeTrue();
    $page->set('picture', UploadedFile::fake()->create('virus.exe', 10))->call('storePicture')->assertHasErrors('picture');

    $unused = "labs/{$this->lab->id}/branding/frame-unused.png";
    $logo = "labs/{$this->lab->id}/branding/logo.png";
    foreach ([$unused, $logo] as $path) {
        $disk->put($path, 'x');
    }
    $page->call('save', design(['type' => 'image', 'src' => $stored['path']]));
    Volt::test('pages.lab.header-footer');
    expect($disk->exists($unused))->toBeTrue();

    foreach ([$unused, $logo, $stored['path']] as $path) {
        touch($disk->path($path), time() - 2 * 86400);
    }
    Volt::test('pages.lab.header-footer');
    expect($disk->exists($unused))->toBeFalse()->and($disk->exists($logo))->toBeTrue()->and($disk->exists($stored['path']))->toBeTrue();

    expect(Merger::filesIn('settings_json', $this->lab->fresh()->getAttributes()['settings_json']))->toContain($stored['path']);
});

it('previews the design on the latest report without saving it', function () {
    $page = Volt::test('pages.lab.header-footer');
    expect($page->call('preview', design(words('Only a try')))->effects['returns'][0])->toContain('Only a try')->toContain('Aswad');

    $this->session->delete();
    expect($page->call('preview', design(words('Only a try')))->effects['returns'][0])->toContain('Only a try')
        ->and($this->lab->fresh()->setting(Frame::SETTING))->toBeNull()
        ->and($page->call('qr', 'www.example.test')->effects['returns'][0]['size'])->toBeGreaterThan(20);
});

it('offers ready designs that fit, on both paper sizes', function (string $size) {
    $this->lab->update(['settings_json' => ['reports' => ['paper_size' => $size]]]);
    $designs = Designs::all($this->lab->fresh());
    expect($designs)->toHaveCount(7);

    foreach ($designs as $key => $design) {
        $clean = Frame::normalize($design['frame'], $this->lab->id);
        foreach (Frame::BANDS as $band) {
            foreach ($clean[$band]['items'] as $n => $i) {
                $was = $design['frame'][$band]['items'][$n];
                expect([$i['x'], $i['y'], $i['w']])->toEqual([$was['x'], $was['y'], $was['w']], "{$key} {$band} {$n}")
                    ->and($i['x'] + $i['w'])->toBeLessThanOrEqual($clean['w'] + 0.1)->and($i['y'] + $i['h'])->toBeLessThanOrEqual($clean[$band]['h'] + 0.1, "{$key} {$band} {$n}");
            }
        }
    }
})->with(['letter', 'a4']);

it('fits a design to paper of another width', function () {
    $frame = ['w' => 215.9, 'header' => ['h' => 30, 'items' => [['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 215.9, 'h' => 10], ['type' => 'rect', 'x' => 97.95, 'y' => 0, 'w' => 20, 'h' => 10]]], 'footer' => ['h' => 20, 'items' => []]];
    $a4 = Frame::forWidth($frame, 210);

    expect($a4['header']['items'][0])->toMatchArray(['x' => 0.0, 'w' => 210.0])
        ->and($a4['header']['items'][1]['x'] + 10)->toEqualWithDelta(105, 0.01);
});

it('moves a template between a header and footer of other heights', function () {
    $layout = ['orientation' => 'portrait', 'frame' => [40, 49], 'pages' => [['blocks' => [['id' => 'a', 'type' => 'text', 'x' => 10, 'y' => 40, 'w' => 50, 'h' => 20, 'options' => []], ['id' => 'b', 'type' => 'text', 'x' => 10, 'y' => 200, 'w' => 50, 'h' => 48, 'options' => []]]]]];

    $lower = Layout::refit($layout, [20.0, 20.0]);
    expect(array_column($lower['pages'][0]['blocks'], 'y'))->toEqual([20, 180])->and($lower['frame'])->toBe([20.0, 20.0]);
    $less = Layout::refit($layout, [60.0, 80.0])['pages'][0]['blocks'];
    expect($less[0]['y'])->toEqual(60)->and($less[1]['y'] + $less[1]['h'])->toBeLessThanOrEqual(297 - 80 + 0.2)->and($less[1]['h'])->toBeLessThan(48)
        ->and(Layout::refit(Arr::except($layout, 'frame'), [60.0, 80.0]))->toBe(Arr::except($layout, 'frame'));
});

it('puts the header and footer on an own template only when asked', function () {
    $blocks = [['id' => 'c', 'type' => 'clinic', 'x' => 10, 'y' => 10, 'w' => 90, 'h' => 20], ['id' => 't', 'type' => 'title', 'x' => 10, 'y' => 61, 'w' => 90, 'h' => 8], ['id' => 's', 'type' => 'signature', 'x' => 130, 'y' => 250, 'w' => 60, 'h' => 30], ['id' => 'p', 'type' => 'page_number', 'x' => 150, 'y' => 287, 'w' => 50, 'h' => 5]];
    $template = ReportTemplate::create(['name' => 'Own', 'layout_json' => Layout::normalize(['pages' => [['blocks' => $blocks]]])]);
    $this->lab->update(['settings_json' => ['reports' => ['frame' => Frame::normalize(design(words('Hearing for everyone')), $this->lab->id)]]]);
    $url = route('lab.reports.preview', [$this->session, 'template' => $template->id]);
    $this->get($url)->assertDontSee('Hearing for everyone')->assertSee('oto-rb-signature', false);

    // This design has no signature, so the template keeps its own.
    $page = Volt::test('pages.lab.report-designer', ['templateKey' => (string) $template->id]);
    $layout = $page->call('useFrame', $template->layout_json, true)->effects['returns'][0];
    expect(array_column($layout['pages'][0]['blocks'], 'type'))->toBe(['title', 'signature'])->and($layout['frame'])->toEqual([30, 20])->and($layout['pages'][0]['blocks'][0]['y'])->toEqual(30);
    $page->call('save', $layout, 'Own', '', false)->assertHasNoErrors();
    $this->get($url)->assertSee('Hearing for everyone');

    expect($page->call('useFrame', $layout, false)->effects['returns'][0])->not->toHaveKey('frame')
        ->and($page->call('renderFrame', 0, 2, 'portrait')->effects['returns'][0])->toContain('Hearing for everyone');
});
