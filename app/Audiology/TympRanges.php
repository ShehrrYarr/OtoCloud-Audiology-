<?php

namespace App\Audiology;

/**
 * "Normal Tympanometric Ranges" reference table, worded as on the clinic's
 * printed sheet. Shown at the bottom of the IMP screen and on reports.
 *
 * The type, its text and the chart's normal box follow the same limits
 * (decided with the clinic, 2027-01-01).
 */
final class TympRanges
{
    public const TITLE = 'Normal Tympanometric Ranges';

    public const GROUPS = ['Children (0-7y)', 'Adults (7y+)'];

    /** Measure => [children, adults]. */
    public const ROWS = [
        'Pressure' => ['+50 to -150 daPa', '+50 to -50 daPa'],
        'Compliance' => ['0.2 to 1.6 ml', '0.3 to 1.6 ml'],
        'ECV' => ['0.4 to 1 ml', '0.6 to 2 ml'],
    ];

    public const REFERENCE = 'Reference: British Society of Audiology';

    /** The rows above as numbers, limits included. */
    private const CHILD = ['pressure' => [-150, 50], 'compliance' => [0.2, 1.6], 'volume' => [0.4, 1.0]];

    private const ADULT = ['pressure' => [-50, 50], 'compliance' => [0.3, 1.6], 'volume' => [0.6, 2.0]];

    /**
     * @param  ?int  $ageYears  on the day of the test; adult limits when unknown
     * @return array{pressure: array{0: int, 1: int}, compliance: array{0: float, 1: float}, volume: array{0: float, 1: float}} in daPa and ml
     */
    public static function normal(?int $ageYears): array
    {
        return $ageYears !== null && $ageYears < 7 ? self::CHILD : self::ADULT;
    }
}
