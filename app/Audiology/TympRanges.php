<?php

namespace App\Audiology;

/**
 * "Normal Tympanometric Ranges" reference table, worded as on the clinic's
 * printed sheet. Shown at the bottom of the IMP screen and on reports.
 *
 * Reference only: the chart's normal box and the suggested type use Jerger's
 * own limits, which differ (decided with the clinic, 2026-12-28).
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
}
