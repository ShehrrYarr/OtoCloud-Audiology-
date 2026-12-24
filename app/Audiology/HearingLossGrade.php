<?php

namespace App\Audiology;

use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\HearingScale;
use App\Models\AudiogramPoint;
use Illuminate\Support\Collection;

/**
 * Pure-tone average (air conduction, HL curve) and hearing-loss grade on a
 * chosen scale (BSA, WHO or ASHA), each with its own PTA frequencies.
 * Masked thresholds win over unmasked at a frequency; a no-response point
 * counts at its presentation level. A missing frequency means no grade.
 */
final class HearingLossGrade
{
    /**
     * @param  Collection<int, AudiogramPoint>  $points
     * @return array{pta: float|null, grade: string|null, tone: string|null, missing: list<int>, scale: string, range: string}
     */
    public static function forEar(Collection $points, Ear $ear, HearingScale $scale = HearingScale::DEFAULT): array
    {
        $air = $points->filter(fn (AudiogramPoint $p) => $p->ear === $ear
            && $p->conduction === Conduction::Air
            && $p->curve_type === CurveType::HL);

        $values = [];
        $missing = [];

        foreach ($scale->frequencies() as $frequency) {
            $atFrequency = $air->where('frequency_hz', $frequency);
            $point = $atFrequency->firstWhere('masked', true) ?? $atFrequency->first();

            if ($point) {
                $values[] = $point->db_hl;
            } else {
                $missing[] = $frequency;
            }
        }

        $result = ['pta' => null, 'grade' => null, 'tone' => null, 'missing' => $missing, 'scale' => $scale->label(), 'range' => $scale->rangeLabel()];

        if ($missing !== []) {
            return $result;
        }

        $pta = round(array_sum($values) / count($values), 1);
        [$label, $tone] = $scale->grade($pta);

        return [...$result, 'pta' => $pta, 'grade' => $label, 'tone' => $tone];
    }

    /** @return array{0: string, 1: string} [label, tone] */
    public static function grade(float $pta, HearingScale $scale = HearingScale::DEFAULT): array
    {
        return $scale->grade($pta);
    }

    /** "0.25, 0.5 kHz" style list for a "needs …" hint. */
    public static function describeMissing(array $missing): string
    {
        return collect($missing)->map(fn (int $f) => rtrim(rtrim(number_format($f / 1000, 3, '.', ''), '0'), '.'))->implode(', ').' kHz';
    }
}
