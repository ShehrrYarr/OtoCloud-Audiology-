<?php

use App\Diagnostics\Calculations;
use App\Diagnostics\Catalog;
use App\Reports\BlockCatalog;
use Illuminate\Support\Facades\Validator;

it('defines every extended test with valid rules and a report block', function (string $key) {
    $module = Catalog::get($key);

    expect($module)->toHaveKeys(['label', 'group', 'intro', 'sections'])
        ->and(Catalog::GROUPS[$module['group']]['modules'])->toContain($key)
        ->and(BlockCatalog::exists($key))->toBeTrue()
        ->and(Validator::make([], Catalog::rules($key))->passes())->toBeTrue();
})->with(fn () => Catalog::keys());

it('cleans empty values and casts numbers', function () {
    expect(Catalog::cleanPayload('quicksin', [
        'condition' => 'right', 'level' => '70', 'notes' => '  ',
        'lists' => [['list' => '3', 'correct' => '24'], ['list' => '', 'correct' => null], ['list' => '5', 'correct' => '22.5']],
    ]))->toBe([
        'condition' => 'right', 'level' => 70,
        'lists' => [['list' => 3, 'correct' => 24], ['list' => 5, 'correct' => 22.5]],
    ]);
});

it('computes SISI scores and interpretation', function (int $heard, int $score, string $result) {
    expect(Calculations::compute('sisi_score', ['heard' => $heard], []))->toBe($score)
        ->and(Calculations::compute('sisi_result', ['heard' => $heard], []))->toBe($result);
})->with([[16, 80, 'Positive'], [14, 70, 'Positive'], [10, 50, 'Questionable'], [6, 30, 'Negative'], [0, 0, 'Negative']]);

it('computes QuickSIN SNR loss and its average', function () {
    $data = ['lists' => [['correct' => 24], ['correct' => 22]]];

    expect(Calculations::compute('snr_loss', ['correct' => 24], $data))->toBe(1.5)
        ->and(Calculations::summary('quicksin', $data)[0][1])->toBe('2.5 dB — Normal / near-normal')
        ->and(Calculations::quickSinDegree(10))->toBe('Moderate SNR loss');
});

it('computes MLD, OAE SNR and band pass with the configured criterion', function () {
    expect(Calculations::compute('mld', [], ['so_no' => 52, 'spi_no' => 40]))->toBe(12.0)
        ->and(Calculations::compute('snr', ['dp' => 0.4, 'noise' => -8.2], []))->toBe(8.6)
        ->and(Calculations::compute('band_pass', ['dp' => 0.4, 'noise' => -8.2], ['snr_criterion' => 6]))->toBe('Yes')
        ->and(Calculations::compute('band_pass', ['dp' => 0.4, 'noise' => -8.2], ['snr_criterion' => 10]))->toBe('No')
        ->and(Calculations::compute('snr', ['dp' => 1], []))->toBeNull();

    $summary = Calculations::summary('dpoae', ['bands' => ['right' => [1000 => ['dp' => 5, 'noise' => -5], 2000 => ['dp' => 0, 'noise' => -2]]]]);
    expect($summary)->toHaveCount(1)->and($summary[0][1])->toBe('1 of 2');
});
