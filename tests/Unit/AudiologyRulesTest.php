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
        ->and($peak)->toBe([-28, 0.33])
        ->and(end($curve))->toBe([200, 0.0]);
});

it('draws real-looking sides: gradual on both sides, dipping below zero at strong negative pressure', function () {
    // The reference Diagnostic Suite recording: pressure -26, compliance 0.88, gradient 101.
    $curve = collect(TympCurve::generate(-26, 0.88, 101))->mapWithKeys(fn ($p) => [$p[0] => $p[1]]);
    $at = fn (int $daPa) => $curve[$daPa];

    expect($curve->keys()->first())->toBe(-390)        // the Diagnostic Suite sweep: -390 … +200 daPa
        ->and($curve->keys()->last())->toBe(200)
        ->and($at(-130))->toBeGreaterThan(0.14)        // one width below the peak: still ~20 % up, not flat
        ->and($at(80))->toBeGreaterThan(0.12)          // one width above the peak
        ->and($at(-30))->toBeGreaterThan($at(-130))
        ->and($at(-390))->toBeLessThan(-0.1)->toBeGreaterThan(-0.2)   // settles just below zero
        ->and($at(200))->toBe(0.0);                  // compensated at +200 daPa
});

it('keeps the full peak height when the peak falls on the 10 daPa grid', function () {
    $peak = collect(TympCurve::generate(-30, 0.88, 101))->sortByDesc(fn ($p) => $p[1])->first();

    expect($peak)->toBe([-30, 0.88]);
});

it('draws a flat trace for type B', function () {
    $values = collect(TympCurve::generate(null, 0.05, null))->pluck(1);

    expect($values->max() - $values->min())->toBeLessThan(0.05);
});
