<?php

use App\Audiology\AbrNorms;
use Illuminate\Support\Carbon;

/* Examples read from PATH MEDICAL's published table, insert earphones. */

it('gives the published normal times', function (string $stimulus, string $wave, int $level, string $age, float $rate, ?array $range) {
    expect(AbrNorms::range($stimulus, $wave, $level, $age, $rate))->toBe($range);
})->with([
    'adult chirp at 20 Hz' => ['chirp', 'V', 80, 'adult', 20.1, [5.55, 6.67]],
    'newborn chirp at 10 Hz' => ['chirp', 'V', 10, 'newborn', 10, [10.04, 12.24]],
    'one year, chirp at 10 Hz' => ['chirp', 'III', 40, '12m', 10, [5.84, 7.16]],
    'later at a faster rate' => ['chirp', 'V', 80, 'adult', 40, [5.75, 6.87]],
    'nothing for wave I of a chirp' => ['chirp', 'I', 80, 'adult', 20, null],
    'nothing above 80 dB' => ['click', 'V', 95, 'adult', 20, null],
]);

it('chooses the table by age on the day of the test', function (?string $born, string $group) {
    expect(AbrNorms::ageGroup($born ? Carbon::parse($born) : null, Carbon::parse('2026-12-15 10:00')))->toBe($group);
})->with([
    ['2026-12-01', 'newborn'], ['2026-10-15', '2m'], ['2026-06-15', '6m'], ['2025-12-15', '12m'], ['2024-12-01', 'adult'], ['1980-01-01', 'adult'], [null, 'adult'],
]);
