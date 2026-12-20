<?php

namespace App\Audiology;

/**
 * Generates a smooth tympanogram trace from the four numbers a clinician
 * types in. The peak sits at the pressure/compliance point; "gradient" is
 * treated as the tympanometric width (daPa at half peak height).
 */
final class TympCurve
{
    public const FROM = -400;

    public const TO = 200;

    public const STEP = 10;

    /**
     * @return list<array{0: int, 1: float}> [pressure daPa, compliance ml]
     */
    public static function generate(?int $pressure, ?float $compliance, ?int $gradient): array
    {
        if ($compliance === null) {
            return [];
        }

        $points = [];

        if ($pressure === null || $compliance < 0.1) {
            // Type B: essentially flat.
            for ($p = self::FROM; $p <= self::TO; $p += self::STEP) {
                $points[] = [$p, round(max(0, $compliance) * 0.6 + 0.01 * sin($p / 37), 3)];
            }

            return $points;
        }

        $width = max(30, min(400, $gradient ?? 100));
        $sigma = $width / 2.355;

        for ($p = self::FROM; $p <= self::TO; $p += self::STEP) {
            // Slightly slower fall on the negative side, like real traces.
            $s = $p < $pressure ? $sigma * 1.15 : $sigma;
            $value = $compliance * exp(-(($p - $pressure) ** 2) / (2 * $s ** 2));
            $points[] = [$p, round($value, 3)];
        }

        return $points;
    }
}
