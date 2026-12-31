<?php

use App\Audiology\HearingLossGrade;
use App\Audiology\HearingLossType;
use App\Audiology\Jerger;
use App\Audiology\TympCurve;
use App\Audiology\TympRanges;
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

it('names the degree from the mildest to the worst threshold', function (array $levels, string $degree, ?string $label = null) {
    $ear = HearingLossGrade::forEar(earPoints(array_combine([250, 500, 1000, 2000, 4000], $levels)), Ear::Right);
    expect($ear['grade'])->toBe($degree)->and($ear['label'])->toBe($label ?? $degree);
})->with([
    'normal up to 25' => [[25, 25, 25, 25, 25], 'Normal hearing'],
    'mild' => [[26, 30, 40, 40, 40], 'Mild'],
    'mild to moderate' => [[30, 35, 40, 41, 55], 'Mild to moderate'],
    'mild to moderately severe, nothing moderate' => [[30, 30, 40, 60, 70], 'Mild to moderately severe'],
    'mild to moderate to moderately severe' => [[30, 40, 50, 60, 70], 'Mild to moderate to moderately severe'],
    'mild to severe' => [[30, 40, 50, 60, 90], 'Mild to moderate to severe'],
    'mild to profound' => [[30, 40, 50, 60, 95], 'Mild to moderately severe to profound'],
    'moderate' => [[41, 45, 50, 55, 55], 'Moderate'],
    'moderate to moderately severe' => [[41, 45, 50, 55, 70], 'Moderate to moderately severe'],
    'moderate to severe' => [[45, 50, 60, 70, 90], 'Moderate to severe'],
    'moderate to profound' => [[45, 50, 60, 70, 'NR'], 'Moderate to severe to profound'],
    'moderately severe' => [[56, 60, 60, 65, 70], 'Moderately severe'],
    'moderately severe to severe' => [[56, 60, 60, 65, 71], 'Moderately severe to severe'],
    'moderately severe to profound' => [[56, 60, 60, 65, 95], 'Moderately severe to profound'],
    'severe' => [[71, 75, 80, 85, 90], 'Severe'],
    'severe to profound' => [[71, 75, 80, 85, 120], 'Severe to profound'],
    'profound' => [[91, 95, 100, 'NR', 'NR'], 'Profound'],
    'rising curve, same order' => [[80, 70, 50, 45, 45], 'Moderate to severe'],
    'high only' => [[10, 10, 15, 20, 60], 'Moderately severe', 'Moderately severe, high frequencies'],
    'mid and high' => [[10, 20, 30, 40, 50], 'Mild to moderate', 'Mild to moderate, mid and high frequencies'],
    'low only' => [[50, 40, 20, 10, 10], 'Mild to moderate', 'Mild to moderate, low frequencies'],
    'low and high' => [[30, 30, 20, 10, 40], 'Mild', 'Mild, low and high frequencies'],
]);

it('counts the frequencies between, but not 6 and 8 kHz, for the degree', function () {
    $levels = level(20);
    expect(HearingLossGrade::forEar(earPoints($levels + [125 => 60, 6000 => 80, 8000 => 90]), Ear::Right)['label'])->toBe('Normal hearing')
        ->and(HearingLossGrade::forEar(earPoints($levels + [3000 => 45]), Ear::Right)['label'])->toBe('Moderate, high frequencies')
        ->and(HearingLossType::forEar(earPoints($levels + [3000 => 45], $levels + [3000 => 40]), Ear::Right))->type->toBe('sensorineural')->frequencies->toBe([3000]);
});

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
    'clinic: 25 dB bone is normal' => [HearingScale::Clinic, 50, 25, 'conductive'],
    'clinic: 26 dB bone is raised' => [HearingScale::Clinic, 50, 26, 'mixed'],
    'clinic: 25 dB air is normal' => [HearingScale::Clinic, 25, 20, null],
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

it('suggests a Jerger type from 226 Hz values by the normal ranges for the age', function (?int $pressure, ?float $compliance, ?string $type, ?int $age = null) {
    expect(Jerger::classify($pressure, $compliance, $age))->toBe($type);
})->with([
    'normal' => [-28, 0.33, 'A'],
    'negative pressure' => [-160, 0.35, 'C'],
    'negative pressure, low compliance' => [-160, 0.25, 'Cs'],
    'negative pressure, just normal compliance' => [-160, 0.3, 'C'],
    'negative pressure, high compliance' => [-160, 2.4, 'C'],
    'negative pressure, flat' => [-160, 0.09, 'B'],
    'flat' => [-50, 0.09, 'B'],
    'adult, just not flat' => [-50, 0.1, 'As', 30],
    'adult, upper As' => [0, 0.29, 'As', 7],
    'adult, lowest normal' => [-50, 0.3, 'A', 7],
    'adult, highest normal' => [50, 1.6, 'A', 30],
    'adult, first Ad' => [-20, 1.61, 'Ad', 30],
    'adult, first C' => [-51, 1.0, 'C', 30],
    'adult, first Cs' => [-51, 0.29, 'Cs', 30],
    'above the pressure range' => [80, 1.0, 'A', 30],
    'child, flat' => [0, 0.09, 'B', 3],
    'child, just not flat' => [0, 0.1, 'As', 3],
    'child, upper As' => [0, 0.19, 'As', 6],
    'child, lowest normal' => [-150, 0.2, 'A', 6],
    'child, first Ad' => [0, 1.61, 'Ad', 6],
    'child, first C' => [-151, 0.2, 'C', 6],
    'child, first Cs' => [-151, 0.19, 'Cs', 6],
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
    expect(Jerger::classify(0, 0.8, null, 1000))->toBeNull();
});

it('mentions pressure above the range and a high compliance with Type C', function (string $type, int $pressure, float $compliance, string $text, int $probe = 226) {
    expect(Jerger::describe($type, 1.0, 30, $probe, $pressure, $compliance))->toBe($text);
})->with([
    ['A', 50, 0.8, 'Normal Tympanogram'],
    ['A', 51, 0.8, 'Type A with Elevated Positive Pressure'],
    ['As', 80, 0.2, 'Low Compliance with Elevated Positive Pressure'],
    ['Ad', 80, 1.9, 'High Compliance with Elevated Positive Pressure'],
    ['C', -120, 1.6, 'Normal Compliance with Reduced Middle Ear Pressure Suggesting ETD'],
    ['C', -120, 1.9, 'High Compliance with Reduced Middle Ear Pressure Suggesting ETD'],
    ['A', 80, 0.8, 'Normal Tympanogram', 1000],
]);

it('states the same limits in the table as it uses for the type', function (int $i, int $age) {
    $normal = TympRanges::normal($age);
    expect(TympRanges::ROWS['Pressure'][$i])->toBe("+{$normal['pressure'][1]} to {$normal['pressure'][0]} daPa")
        ->and(TympRanges::ROWS['Compliance'][$i])->toBe("{$normal['compliance'][0]} to {$normal['compliance'][1]} ml")
        ->and(TympRanges::ROWS['ECV'][$i])->toBe("{$normal['volume'][0]} to {$normal['volume'][1]} ml");
})->with([[0, 6], [1, 7]]);

it('draws a curve for every pressure that can be entered', function () {
    foreach ([...range(-600, 400, 25), 199, 201] as $pressure) {
        foreach ([null, 30, 150] as $gradient) {
            $heights = collect(TympCurve::generate($pressure, 1.0, $gradient))->pluck(1);
            expect($heights->max())->toBeLessThanOrEqual(1.0)->and($heights->min())->toBeGreaterThan(-0.9);
        }
        expect(TympCurve::generate($pressure, 1.0, 400))->not->toBeEmpty();
    }
    expect(collect(TympCurve::generate(200, 0.8, 90))->last())->toBe([200, 0.8]);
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
