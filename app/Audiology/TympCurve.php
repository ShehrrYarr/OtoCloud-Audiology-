<?php

namespace App\Audiology;

/**
 * Generates a tympanogram trace from the four numbers a clinician types in.
 *
 * The shape follows real Diagnostic Suite recordings (226 Hz, compensated at
 * +200 daPa): a sharp peak with long, gradual sides rather than a narrow bell,
 * and on the negative-pressure side a slight dip below zero towards the end of
 * the sweep. "Gradient" is the tympanometric width (daPa at half peak height).
 *
 * Fitted against 1,374 real OtoAccess curves: at one width from the peak the
 * trace is still ~20 % of the peak, and at -390 daPa it sits ~15 % below zero.
 */
final class TympCurve
{
    /** The Diagnostic Suite sweep runs from +200 down to -390 daPa. */
    public const FROM = -390;

    public const TO = 200;

    public const STEP = 10;

    /** Highest peak pressure (daPa) that is drawn compensated at +200 daPa. */
    private const COMPENSATED_UP_TO = 100;

    /** How far below zero the negative-pressure side settles, as a share of the peak. */
    private const NEGATIVE_DIP = 0.14;

    /** Real traces are a little wider on the negative-pressure side. */
    private const NEGATIVE_WIDTH = 1.2;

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

        for ($p = self::FROM; $p <= self::TO; $p += self::STEP) {
            $points[] = [$p, round(self::height($p, $pressure, $compliance, $width), 3)];
        }

        // The peak rarely falls on the 10 daPa grid: add it so the drawn top is the compliance value.
        if ($pressure > self::FROM && $pressure < self::TO && $pressure % self::STEP !== 0) {
            $points[] = [$pressure, round($compliance, 3)];
            usort($points, fn (array $a, array $b) => $a[0] <=> $b[0]);
        }

        return $points;
    }

    private static function height(int $p, int $peak, float $compliance, int $width): float
    {
        // Lorentzian: half height at ±width/2, long tails on both sides.
        $shape = fn (float $at) => 1 / (1 + (2 * ($at - $peak) / ($at < $peak ? $width * self::NEGATIVE_WIDTH : $width)) ** 2);

        // Compensated at +200 daPa like the Diagnostic Suite: zero there, the peak still equals the compliance.
        // A peak close to +200 can't be: the curve would fall far below zero, and have no height at 200 itself.
        $base = $peak > self::COMPENSATED_UP_TO ? 0.0 : $shape(self::TO);
        $value = $compliance * ($shape($p) - $base) / (1 - $base);

        if ($p > $peak) {
            return max(0.0, $value);
        }

        // Ear-canal walls give way at strong negative pressure: the trace drifts below zero,
        // setting in about 1.5 widths below the peak so the side near the peak keeps its height.
        $onset = fn (float $d) => 1 / (1 + exp(-($d - 1.5) / 0.6));
        $dip = ($onset(($peak - $p) / $width) - $onset(0)) / (1 - $onset(0));   // exactly 0 at the peak

        return $value - self::NEGATIVE_DIP * $compliance * $dip;
    }
}
