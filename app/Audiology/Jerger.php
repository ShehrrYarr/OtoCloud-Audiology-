<?php

namespace App\Audiology;

/**
 * Informational Jerger tympanogram type from 226 Hz values (adult norms).
 * The clinician can override it; other probe tones are not classified.
 */
final class Jerger
{
    /** Worded by the clinic (2026-12-28). Type B also depends on the ear canal volume: see describe(). */
    public const TYPES = [
        'A' => 'Normal Tympanogram',
        'As' => 'Low Compliance',
        'Ad' => 'High Compliance',
        'B' => 'Flat Tympanogram',
        'C' => 'Normal Compliance with Reduced Middle Ear Pressure Suggesting ETD',
        'Cs' => 'Low Compliance with Reduced Middle Ear Pressure Suggesting ETD',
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
            return $compliance < self::NORMAL_COMPLIANCE[0] ? 'Cs' : 'C';
        }

        if ($compliance < self::NORMAL_COMPLIANCE[0]) {
            return 'As';
        }

        if ($compliance > self::NORMAL_COMPLIANCE[1]) {
            return 'Ad';
        }

        return 'A';
    }

    /**
     * The clinic's text for a type, as printed on reports. A flat tympanogram
     * suggests a cause only when the ear canal volume supports it; the volume
     * limits are for a 226 Hz probe.
     */
    public static function describe(string $type, ?float $volume = null, ?int $ageYears = null, int $probeHz = 226): string
    {
        $text = self::TYPES[$type] ?? "Type {$type}";

        if ($type !== 'B' || $volume === null || $probeHz !== 226) {
            return $text;
        }

        [$low, $high] = TympRanges::earCanalVolume($ageYears);

        return $text.match (true) {
            $volume > $high => ' with Large Ear Canal Volume Suggesting T.M Perforation',
            $volume < $low => ' with Reduced ECV Suggesting Wax',
            default => ' with Normal Ear Canal Volume Suggesting OME',
        };
    }
}
