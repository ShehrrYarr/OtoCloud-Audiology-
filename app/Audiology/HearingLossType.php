<?php

namespace App\Audiology;

use App\Enums\Conduction;
use App\Enums\Ear;
use App\Enums\HearingScale;
use App\Models\AudiogramPoint;
use Illuminate\Support\Collection;

/**
 * Type of hearing loss from the averages, by the clinic's rules:
 *
 *   AC raised, BC normal, gap >= 10 dB   conductive
 *   AC raised, BC raised, gap < 10 dB    sensorineural
 *   AC raised, BC raised, gap >= 10 dB   mixed
 *
 * "Normal" is the normal limit of the chosen scale (Clinic 25, BSA 20, ASHA 15 dB HL).
 * AC is the scale's own PTA; BC and the gap are averaged over the PTA
 * frequencies tested in both, at least three. On the Clinic scale only the
 * frequencies with a raised AC count, so a loss of the high frequencies gets
 * the type it has there; with one or two of them, all must be tested. Anything that fits no rule gets
 * no type and a reason for the clinician to review it.
 */
final class HearingLossType
{
    public const GAP = 10;

    public const MIN_FREQUENCIES = 3;

    /**
     * @param  Collection<int, AudiogramPoint>  $points
     * @return array{ac: float|null, bc: float|null, gap: float|null, frequencies: list<int>, bone_tested: bool, normal: bool|null, type: string|null, review: string|null}
     */
    public static function forEar(Collection $points, Ear $ear, HearingScale $scale = HearingScale::DEFAULT): array
    {
        $pta = HearingLossGrade::forEar($points, $ear, $scale)['pta'];
        $air = HearingLossGrade::thresholds($points, $ear, Conduction::Air);
        $bone = HearingLossGrade::thresholds($points, $ear, Conduction::Bone);
        $raised = $scale->usesRange() ? HearingLossGrade::raised($points, $ear, $scale)->keys()->all() : [];
        // In-between frequencies such as 3 kHz decide only when nothing else is raised.
        $compare = $raised === [] ? $scale->frequencies() : (array_intersect($scale->frequencies(), $raised) ?: $raised);
        $needed = min(self::MIN_FREQUENCIES, count($compare));
        $shared = array_values(array_filter($compare, fn (int $f) => $air->has($f) && $bone->has($f)));

        $result = ['ac' => $pta, 'bc' => null, 'gap' => null, 'frequencies' => $shared, 'bone_tested' => $bone->isNotEmpty(),
            'normal' => $pta === null ? null : ($scale->usesRange() ? $raised === [] : $scale->isNormal($pta)), 'type' => null, 'review' => null];

        if ($pta === null) {
            return $result;
        }

        if (count($shared) < $needed) {
            $result['review'] = $result['bone_tested'] && ! $result['normal']
                ? 'Bone conduction was tested at too few frequencies to tell the type.' : null;

            return $result;
        }

        $mean = fn (Collection $levels) => collect($shared)->avg(fn (int $f) => HearingLossGrade::level($levels[$f]));
        $bc = $mean($bone);
        $gap = round($mean($air) - $bc, 1);
        $boneNormal = $scale->isNormal(round($bc, 1));
        $wide = $gap >= self::GAP;

        $result['bc'] = round($bc, 1);
        $result['gap'] = $gap;
        $result['type'] = match (true) {
            $result['normal'] => null,
            $boneNormal => $wide ? 'conductive' : null,
            default => $wide ? 'mixed' : 'sensorineural',
        };
        $result['review'] = match (true) {
            collect($shared)->contains(fn (int $f) => $bone[$f]->no_response) => 'Bone conduction had no response at one or more frequencies (counted as '.HearingLossGrade::NO_RESPONSE.' dB), which can hide an air-bone gap.',
            $result['normal'] && $wide => 'Air conduction is normal, but there is an air-bone gap.',
            $result['normal'] && ! $boneNormal => 'Air conduction is normal, but bone conduction is raised.',
            ! $result['normal'] && $result['type'] === null => 'Air conduction is raised and bone conduction is normal, but the gap is under '.self::GAP.' dB.',
            default => null,
        };

        return $result;
    }
}
