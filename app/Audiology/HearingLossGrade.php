<?php

namespace App\Audiology;

use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Models\AudiogramPoint;
use Illuminate\Support\Collection;

/**
 * Pure-tone average (0.5, 1, 2, 4 kHz air conduction) and the WHO 2021
 * hearing-loss grade. Masked thresholds win over unmasked at a frequency;
 * a no-response point counts at its presentation level.
 */
final class HearingLossGrade
{
    public const PTA_FREQUENCIES = [500, 1000, 2000, 4000];

    /** [upper bound (exclusive), label, Bootstrap tone] — WHO World Report on Hearing (2021). */
    public const GRADES = [
        [20, 'Normal hearing', 'success'],
        [35, 'Mild', 'info'],
        [50, 'Moderate', 'warning'],
        [65, 'Moderately severe', 'orange'],
        [80, 'Severe', 'danger'],
        [95, 'Profound', 'danger'],
        [PHP_INT_MAX, 'Complete or total', 'dark'],
    ];

    /**
     * @param  Collection<int, AudiogramPoint>  $points
     * @return array{pta: float|null, grade: string|null, tone: string|null, missing: list<int>}
     */
    public static function forEar(Collection $points, Ear $ear): array
    {
        $air = $points->filter(fn (AudiogramPoint $p) => $p->ear === $ear
            && $p->conduction === Conduction::Air
            && $p->curve_type === CurveType::HL);

        $values = [];
        $missing = [];

        foreach (self::PTA_FREQUENCIES as $frequency) {
            $atFrequency = $air->where('frequency_hz', $frequency);
            $point = $atFrequency->firstWhere('masked', true) ?? $atFrequency->first();

            if ($point) {
                $values[] = $point->db_hl;
            } else {
                $missing[] = $frequency;
            }
        }

        if ($missing !== []) {
            return ['pta' => null, 'grade' => null, 'tone' => null, 'missing' => $missing];
        }

        $pta = round(array_sum($values) / count($values), 1);
        [$label, $tone] = self::grade($pta);

        return ['pta' => $pta, 'grade' => $label, 'tone' => $tone, 'missing' => []];
    }

    /** @return array{0: string, 1: string} */
    public static function grade(float $pta): array
    {
        foreach (self::GRADES as [$upper, $label, $tone]) {
            if ($pta < $upper) {
                return [$label, $tone];
            }
        }

        return ['Complete or total', 'dark'];
    }
}
