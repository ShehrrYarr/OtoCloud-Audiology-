<?php

use App\Charts\AudiogramChart;

it('keeps a quarter octave before 125 Hz and half an octave after the last frequency', function (bool $hf, int $last) {
    $g = AudiogramChart::geometry($hf);
    $chart = new AudiogramChart('right', collect(), ['hf' => $hf]);
    $perOctave = $g['plotWidth'] / $g['spanOctaves'];
    $plotRight = $g['left'] + $g['plotWidth'];

    expect($g['padOctaves'])->toBe(0.25)
        ->and($chart->x(125) - $g['left'])->toEqualWithDelta(0.25 * $perOctave, 0.01)
        ->and($plotRight - $chart->x($last))->toEqualWithDelta(0.5 * $perOctave, 0.01);
})->with([
    'standard' => [false, 8000],
    'high frequency' => [true, 20000],
]);

it('keeps the frequency spacing the chart had before the margin was halved', function () {
    $g = AudiogramChart::geometry();

    // Before: 460 wide, 398 plot units over 7 octaves (6 + two half-octave margins).
    expect($g['width'])->toBe(446)
        ->and($g['plotWidth'] / $g['spanOctaves'])->toEqualWithDelta(398 / 7, 0.1);
});
