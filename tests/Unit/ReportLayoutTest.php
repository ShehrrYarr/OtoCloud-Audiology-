<?php

use App\Reports\BlockCatalog;
use App\Reports\BuiltInTemplates;
use App\Reports\Layout;

it('keeps only known blocks and options with sane values', function () {
    $layout = Layout::normalize(['orientation' => 'sideways', 'pages' => [['blocks' => [
        ['id' => 'ok', 'type' => 'title', 'x' => -20, 'y' => 400, 'w' => 500, 'h' => 0.5, 'options' => [
            'text' => str_repeat('A', 300), 'align' => 'diagonal', 'font_size' => 999, 'color' => 'red;x', 'evil' => '<script>',
        ]],
        ['id' => 'nope', 'type' => 'unknown_block'],
        ['id' => 'ok', 'type' => 'audiogram', 'options' => ['ear' => 'left', 'overlays' => ['banana', 'hack'], 'tinted' => true]],
    ]]]], 7);

    $blocks = $layout['pages'][0]['blocks'];
    expect($layout['orientation'])->toBe('portrait')
        ->and($blocks)->toHaveCount(2)
        ->and($blocks[0])->toMatchArray(['x' => 0.0, 'w' => 210.0, 'h' => 2.0])
        ->and($blocks[0]['y'])->toBe(295.0)
        ->and(strlen($blocks[0]['options']['text']))->toBe(200)
        ->and($blocks[0]['options'])->toMatchArray(['align' => 'left', 'font_size' => 40.0, 'color' => '#1f2937'])
        ->and($blocks[0]['options'])->not->toHaveKey('evil')
        ->and($blocks[1]['id'])->not->toBe('ok')
        ->and($blocks[1]['options'])->toMatchArray(['ear' => 'left', 'overlays' => ['banana']])
        // Graphs on paper have no shading any more; older templates still carry the setting.
        ->and($blocks[1]['options'])->not->toHaveKey('tinted');
});

it('only accepts image blocks pointing at the lab\'s own report assets', function () {
    $block = fn ($path) => Layout::normalize(['pages' => [['blocks' => [['type' => 'image', 'options' => ['path' => $path]]]]]], 7)['pages'][0]['blocks'][0]['options']['path'];

    expect($block('labs/7/report-assets/sig.png'))->toBe('labs/7/report-assets/sig.png')
        ->and($block('labs/8/report-assets/sig.png'))->toBeNull()
        ->and($block('labs/7/report-assets/../../8/x.png'))->toBeNull()
        ->and($block('/etc/passwd'))->toBeNull();
});

it('limits pages and keeps blocks on the page', function () {
    $pages = array_fill(0, 9, ['blocks' => [['type' => 'line', 'x' => 280, 'y' => 10, 'w' => 50, 'h' => 2]]]);
    $layout = Layout::normalize(['orientation' => 'landscape', 'pages' => $pages]);

    expect($layout['pages'])->toHaveCount(Layout::MAX_PAGES)
        ->and($layout['pages'][0]['blocks'][0]['x'])->toBe(247.0);
});

it('ships built-in templates that are already valid and fit on their paper', function (string $key) {
    $layout = BuiltInTemplates::all()[$key]['layout'];
    [$width, $height] = Layout::size('portrait', $layout['size'] ?? 'a4');

    foreach ($layout['pages'] as $page) {
        foreach ($page['blocks'] as $b) {
            expect(BlockCatalog::exists($b['type']))->toBeTrue()
                ->and($b['x'] + $b['w'])->toBeLessThanOrEqual($width)
                ->and($b['y'] + $b['h'])->toBeLessThanOrEqual($height);
        }
    }

    expect(Layout::normalize($layout)['pages'])->toEqual(collect($layout['pages'])->map(fn ($p) => ['blocks' => collect($p['blocks'])->map(fn ($b) => [...$b, 'x' => (float) $b['x'], 'y' => (float) $b['y'], 'w' => (float) $b['w'], 'h' => (float) $b['h'], 'options' => Layout::options($b['type'], $b['options'])])->all()])->all());
})->with(fn () => array_keys(BuiltInTemplates::all()));
