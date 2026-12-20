<?php

namespace App\Audiology;

/**
 * Informational Jerger tympanogram type from 226 Hz values (adult norms).
 * The clinician can override it; other probe tones are not classified.
 */
final class Jerger
{
    public const TYPES = [
        'A' => 'Normal middle-ear function',
        'As' => 'Reduced compliance (stiff system)',
        'Ad' => 'Hyper-compliant (flaccid) eardrum',
        'B' => 'Flat — fluid, perforation or occluded canal',
        'C' => 'Negative middle-ear pressure',
    ];

    public const NORMAL_PRESSURE = [-100, 50];

    public const NORMAL_COMPLIANCE = [0.3, 1.75];

    public static function classify(?int $pressure, ?float $compliance, int $probeHz = 226): ?string
    {
        if ($probeHz !== 226 || $compliance === null) {
            return null;
        }

        if ($compliance < 0.2 || $pressure === null) {
            return 'B';
        }

        if ($pressure < self::NORMAL_PRESSURE[0]) {
            return 'C';
        }

        if ($compliance < self::NORMAL_COMPLIANCE[0]) {
            return 'As';
        }

        if ($compliance > self::NORMAL_COMPLIANCE[1]) {
            return 'Ad';
        }

        return 'A';
    }
}
