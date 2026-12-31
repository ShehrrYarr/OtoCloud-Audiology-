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
 * chosen scale, each with its own PTA frequencies. BSA, WHO and ASHA grade the
 * average; the Clinic scale grades the raised thresholds from 250 Hz to 4 kHz
 * and says where they are when part of the curve is normal.
 * Masked thresholds win over unmasked at a frequency. No response counts as
 * 130 dB and anything better than 0 dB as 0. A missing frequency means no grade.
 */
final class HearingLossGrade
{
    public const NO_RESPONSE = 130;

    /** Up to which frequency a threshold is low, mid or high. */
    public const REGIONS = ['low' => 750, 'mid' => 2000, 'high' => 4000];

    /**
     * @param  Collection<int, AudiogramPoint>  $points
     * @return array{pta: float|null, grade: string|null, tone: string|null, label: string|null, regions: list<string>, help: string|null, missing: list<int>, scale: string, range: string}
     *         label: the grade as shown on screens and reports; regions: where the loss is, empty when it is everywhere; help: key for PortalAccess::gradeHelp()
     */
    public static function forEar(Collection $points, Ear $ear, HearingScale $scale = HearingScale::DEFAULT): array
    {
        $air = self::thresholds($points, $ear, Conduction::Air);

        $values = [];
        $missing = [];

        foreach ($scale->frequencies() as $frequency) {
            if ($point = $air->get($frequency)) {
                $values[] = self::level($point);
            } else {
                $missing[] = $frequency;
            }
        }

        $result = ['pta' => null, 'grade' => null, 'tone' => null, 'label' => null, 'regions' => [], 'help' => null, 'missing' => $missing, 'scale' => $scale->label(), 'range' => $scale->rangeLabel()];

        if ($missing !== []) {
            return $result;
        }

        $pta = round(array_sum($values) / count($values), 1);
        [$grade, $tone] = $scale->grade($pta);

        if (! $scale->usesRange()) {
            return [...$result, 'pta' => $pta, 'grade' => $grade, 'tone' => $tone, 'label' => "{$grade} ({$scale->label()})", 'help' => $grade];
        }

        $raised = self::raised($points, $ear, $scale);
        if ($raised->isEmpty()) {
            [$normal, $tone] = $scale->grade(0);

            return [...$result, 'pta' => $pta, 'grade' => $normal, 'tone' => $tone, 'label' => $normal, 'help' => $normal];
        }

        [$degree, $tone] = $scale->degree($raised->values()->all());
        $regions = self::regions($raised->keys()->all());

        return [...$result, 'pta' => $pta, 'grade' => $degree, 'tone' => $tone, 'regions' => $regions,
            'label' => $degree.($regions ? ', '.implode(' and ', $regions).' frequencies' : ''), 'help' => $regions ? 'Partial' : $grade];
    }

    /**
     * Air thresholds from 250 Hz to 4 kHz that are worse than normal, by frequency.
     *
     * @param  Collection<int, AudiogramPoint>  $points
     * @return Collection<int, int>
     */
    public static function raised(Collection $points, Ear $ear, HearingScale $scale): Collection
    {
        return self::thresholds($points, $ear, Conduction::Air)
            ->filter(fn (AudiogramPoint $p) => $p->frequency_hz >= 250 && $p->frequency_hz <= 4000)
            ->map(fn (AudiogramPoint $p) => self::level($p))
            ->reject(fn (int $db) => $scale->isNormal($db));
    }

    /**
     * @param  list<int>  $frequencies
     * @return list<string> low, mid, high; empty when all three are there
     */
    private static function regions(array $frequencies): array
    {
        $found = array_unique(array_map(fn (int $hz) => collect(self::REGIONS)->search(fn (int $upper) => $hz <= $upper), $frequencies));

        return count($found) === count(self::REGIONS) ? [] : array_values(array_intersect(array_keys(self::REGIONS), $found));
    }

    /**
     * One ear's HL thresholds by frequency, masked before unmasked.
     *
     * @param  Collection<int, AudiogramPoint>  $points
     * @return Collection<int, AudiogramPoint>
     */
    public static function thresholds(Collection $points, Ear $ear, Conduction $conduction): Collection
    {
        return $points
            ->filter(fn (AudiogramPoint $p) => $p->ear === $ear && $p->conduction === $conduction && $p->curve_type === CurveType::HL)
            ->sortByDesc('masked')->unique('frequency_hz')->sortBy('frequency_hz')->keyBy('frequency_hz');
    }

    /** What a threshold counts as in an average. */
    public static function level(AudiogramPoint $point): int
    {
        return $point->no_response ? self::NO_RESPONSE : max(0, $point->db_hl);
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
