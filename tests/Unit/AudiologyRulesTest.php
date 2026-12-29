<?php

use App\Audiology\HearingLossGrade;
use App\Audiology\HearingLossType;
use App\Audiology\Jerger;
use App\Audiology\TympCurve;
use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\HearingScale;
use App\Models\AudiogramPoint;

it('grades a pure-tone average with the WHO 2021 bands', function (float $pta, string $grade) {
    expect(HearingLossGrade::grade($pta, HearingScale::Who)[0])->toBe($grade);
})->with([
    [5, 'Normal hearing'], [19.9, 'Normal hearing'], [20, 'Mild'], [34.9, 'Mild'], [35, 'Moderate'],
    [50, 'Moderately severe'], [65, 'Severe'], [80, 'Profound'], [95, 'Complete or total'],
]);

it('grades a pure-tone average with the BSA 2018 bands', function (float $pta, string $grade) {
    expect(HearingLossGrade::grade($pta, HearingScale::Bsa)[0])->toBe($grade);
})->with([
    [-5, 'Normal hearing'], [20, 'Normal hearing'], [20.2, 'Mild'], [40, 'Mild'], [41, 'Moderate'],
    [70, 'Moderate'], [70.5, 'Severe'], [95, 'Severe'], [96, 'Profound'], [120, 'Profound'],
]);

it('grades a pure-tone average with the ASHA bands', function (float $pta, string $grade) {
    expect(HearingLossGrade::grade($pta, HearingScale::Asha)[0])->toBe($grade);
})->with([
    [15, 'Normal hearing'], [16, 'Slight'], [25, 'Slight'], [26, 'Mild'], [40, 'Mild'], [41, 'Moderate'],
    [55, 'Moderate'], [56, 'Moderately severe'], [70, 'Moderately severe'], [71, 'Severe'], [90, 'Severe'], [91, 'Profound'],
]);

it('averages each scale\'s own frequencies', function () {
    $points = collect([250 => 10, 500 => 20, 1000 => 30, 2000 => 40, 4000 => 60])->map(fn ($db, $f) => new AudiogramPoint([
        'ear' => Ear::Right, 'conduction' => Conduction::Air, 'curve_type' => CurveType::HL, 'masked' => false, 'frequency_hz' => $f, 'db_hl' => $db,
    ]))->values();

    expect(HearingLossGrade::forEar($points, Ear::Right, HearingScale::Bsa))->pta->toBe(32.0)->grade->toBe('Mild')->scale->toBe('BSA')->range->toBe('0.25–4k')
        ->and(HearingLossGrade::forEar($points, Ear::Right, HearingScale::Who))->pta->toBe(37.5)->grade->toBe('Moderate')->range->toBe('0.5–4k')
        ->and(HearingLossGrade::forEar($points, Ear::Right, HearingScale::Asha))->pta->toBe(37.5)->grade->toBe('Mild')->range->toBe('0.5–4k');

    $without250 = $points->reject(fn ($p) => $p->frequency_hz === 250);
    expect(HearingLossGrade::forEar($without250, Ear::Right, HearingScale::Bsa))->pta->toBeNull()->missing->toBe([250])
        ->and(HearingLossGrade::describeMissing([250, 500]))->toBe('0.25, 0.5 kHz');
});

/** Right-ear points: a number is a threshold, 'NR' no response at 70 dB. */
function earPoints(array $air, array $bone = []): Illuminate\Support\Collection
{
    return collect(['air' => $air, 'bone' => $bone])->flatMap(fn ($levels, $conduction) => collect($levels)->map(fn ($db, $f) => new AudiogramPoint([
        'ear' => 'right', 'conduction' => $conduction, 'frequency_hz' => $f, 'db_hl' => $db === 'NR' ? 70 : $db, 'no_response' => $db === 'NR',
    ]))->values());
}

function level(int|string $db, array $except = []): array
{
    return $except + array_fill_keys([250, 500, 1000, 2000, 4000], $db);
}

it('counts no response as 130 dB and better than 0 as 0 in the average', function () {
    expect(HearingLossGrade::forEar(earPoints(level('NR')), Ear::Right))->pta->toBe(130.0)->grade->toBe('Profound')
        ->and(HearingLossGrade::forEar(earPoints(level(10, [250 => -10])), Ear::Right))->pta->toBe(8.0);
});

it('tells the type of loss from AC, BC and the gap', function (HearingScale $scale, int|string $ac, int|string $bc, ?string $type, bool $review = false) {
    $loss = HearingLossType::forEar(earPoints(level($ac), level($bc)), Ear::Right, $scale);
    expect($loss['type'])->toBe($type)->and($loss['review'] !== null)->toBe($review);
})->with([
    'normal' => [HearingScale::Bsa, 20, 15, null],
    'conductive' => [HearingScale::Bsa, 45, 20, 'conductive'],
    'conductive, gap exactly 10' => [HearingScale::Bsa, 25, 15, 'conductive'],
    'sensorineural' => [HearingScale::Bsa, 50, 45, 'sensorineural'],
    'mixed, gap exactly 10' => [HearingScale::Bsa, 50, 40, 'mixed'],
    'ASHA: 20 dB bone is already raised' => [HearingScale::Asha, 45, 20, 'mixed'],
    'ASHA: 15 dB bone is normal' => [HearingScale::Asha, 45, 15, 'conductive'],
    'AC raised, BC normal, small gap' => [HearingScale::Bsa, 24, 18, null, true],
    'AC normal with a gap' => [HearingScale::Bsa, 18, 4, null, true],
    'BC raised, AC normal' => [HearingScale::Bsa, 18, 25, null, true],
    'profound, no bone response: never mixed' => [HearingScale::Bsa, 100, 'NR', 'sensorineural', true],
]);

it('compares AC and BC only where both were tested', function () {
    $bone = level(15);
    unset($bone[250]);
    // AC is 60 at 250 Hz: in the degree, but not in the gap.
    $loss = HearingLossType::forEar(earPoints(level(40, [250 => 60]), $bone), Ear::Right);
    expect($loss)->ac->toBe(44.0)->bc->toBe(15.0)->gap->toBe(25.0)->type->toBe('conductive')->frequencies->toBe([500, 1000, 2000, 4000])->review->toBeNull();

    $few = HearingLossType::forEar(earPoints(level(40), [500 => 10, 1000 => 10]), Ear::Right);
    expect($few)->type->toBeNull()->bc->toBeNull()->review->toContain('too few frequencies');

    expect(HearingLossType::forEar(earPoints(level(40)), Ear::Right))->bone_tested->toBeFalse()->type->toBeNull()->review->toBeNull();
    // One missed bone threshold can hide a gap, so it is pointed out.
    expect(HearingLossType::forEar(earPoints(level(40), level(15, [250 => 'NR'])), Ear::Right)['review'])->toContain('no response');
});

it('splits the chart into bands that cover -10 to 120 dB HL for every scale', function (HearingScale $scale) {
    $bands = $scale->bands();
    expect($bands[0][0])->toBe(-10)->and(end($bands)[1])->toBe(120);
    foreach (array_slice($bands, 1) as $i => $band) {
        expect($band[0])->toBe($bands[$i][1]);
    }
})->with(HearingScale::cases());

it('suggests a Jerger type from 226 Hz values', function (?int $pressure, ?float $compliance, ?string $type) {
    expect(Jerger::classify($pressure, $compliance))->toBe($type);
})->with([
    'normal' => [-28, 0.33, 'A'],
    'negative pressure' => [-160, 0.35, 'C'],
    'negative pressure, low compliance' => [-160, 0.25, 'Cs'],
    'negative pressure, just normal compliance' => [-160, 0.3, 'C'],
    'negative pressure, high compliance' => [-160, 2.4, 'C'],
    'negative pressure, flat' => [-160, 0.1, 'B'],
    'at the pressure limit' => [-100, 0.25, 'As'],
    'flat' => [-50, 0.1, 'B'],
    'no peak' => [null, 0.4, 'B'],
    'stiff' => [0, 0.25, 'As'],
    'flaccid' => [10, 2.2, 'Ad'],
    'no data' => [null, null, null],
]);

it('describes a flat tympanogram by ear canal volume', function (?float $volume, ?int $age, string $text, int $probe = 226) {
    expect(Jerger::describe('B', $volume, $age, $probe))->toBe($text);
})->with([
    'adult, upper limit' => [2.0, 30, 'Flat Tympanogram with Normal Ear Canal Volume Suggesting OME'],
    'adult, large' => [2.01, 30, 'Flat Tympanogram with Large Ear Canal Volume Suggesting T.M Perforation'],
    'adult, small' => [0.59, 7, 'Flat Tympanogram with Reduced ECV Suggesting Wax'],
    'child, upper limit' => [1.0, 6, 'Flat Tympanogram with Normal Ear Canal Volume Suggesting OME'],
    'child, large' => [1.01, 6, 'Flat Tympanogram with Large Ear Canal Volume Suggesting T.M Perforation'],
    'child, small' => [0.39, 0, 'Flat Tympanogram with Reduced ECV Suggesting Wax'],
    'no volume' => [null, 30, 'Flat Tympanogram'],
    'other probe tone' => [1.0, 0, 'Flat Tympanogram', 1000],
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
