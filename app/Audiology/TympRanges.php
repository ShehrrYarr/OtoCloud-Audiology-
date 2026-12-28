<?php

namespace App\Audiology;

/**
 * "Normal Tympanometric Ranges" reference table, worded as on the clinic's
 * printed sheet. Shown at the bottom of the IMP screen and on reports.
 *
 * The ear canal volume limits also choose the Type B text. Pressure and
 * compliance are for reference only: the chart's normal box and the suggested
 * type use Jerger's own limits, which differ (decided with the clinic, 2026-12-28).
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

    /** @return array{0: float, 1: float} normal ear canal volume in ml, as in the ECV row; adult limits when the age is unknown */
    public static function earCanalVolume(?int $ageYears): array
    {
        return $ageYears !== null && $ageYears < 7 ? [0.4, 1.0] : [0.6, 2.0];
    }
}
