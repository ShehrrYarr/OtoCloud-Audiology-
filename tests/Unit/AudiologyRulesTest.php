<?php

use App\Audiology\HearingLossGrade;
use App\Audiology\Jerger;
use App\Audiology\TympCurve;

it('grades a pure-tone average with the WHO 2021 bands', function (float $pta, string $grade) {
    expect(HearingLossGrade::grade($pta)[0])->toBe($grade);
})->with([
    [5, 'Normal hearing'], [19.9, 'Normal hearing'], [20, 'Mild'], [34.9, 'Mild'], [35, 'Moderate'],
    [50, 'Moderately severe'], [65, 'Severe'], [80, 'Profound'], [95, 'Complete or total'],
]);

it('suggests a Jerger type from 226 Hz values', function (?int $pressure, ?float $compliance, ?string $type) {
    expect(Jerger::classify($pressure, $compliance))->toBe($type);
})->with([
    'normal' => [-28, 0.33, 'A'],
    'negative pressure' => [-160, 0.35, 'C'],
    'flat' => [-50, 0.1, 'B'],
    'no peak' => [null, 0.4, 'B'],
    'stiff' => [0, 0.25, 'As'],
    'flaccid' => [10, 2.2, 'Ad'],
    'no data' => [null, null, null],
]);

it('only classifies the 226 Hz probe tone', function () {
    expect(Jerger::classify(0, 0.8, 1000))->toBeNull();
});

it('generates a tympanogram whose peak matches the entered values', function () {
    $curve = TympCurve::generate(-28, 0.33, 96);
    $peak = collect($curve)->sortByDesc(fn ($p) => $p[1])->first();

    expect($curve)->not->toBeEmpty()
        ->and(abs($peak[0] - (-28)))->toBeLessThanOrEqual(TympCurve::STEP)
        ->and($peak[1])->toBeLessThanOrEqual(0.33)->toBeGreaterThan(0.3)
        ->and(end($curve)[1])->toBeLessThan(0.01);
});

it('draws a flat trace for type B', function () {
    $values = collect(TympCurve::generate(null, 0.05, null))->pluck(1);

    expect($values->max() - $values->min())->toBeLessThan(0.05);
});
