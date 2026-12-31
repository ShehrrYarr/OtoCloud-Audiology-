<?php

namespace App\Audiology;

/**
 * Informational Jerger tympanogram type from 226 Hz values, by the normal
 * ranges for the patient's age (TympRanges). The clinician can override it; other probe tones are not classified.
 */
final class Jerger
{
    /** Worded by the clinic (2026-12-28). The values can change the text: see describe(). */
    public const TYPES = [
        'A' => 'Normal Tympanogram',
        'As' => 'Low Compliance',
        'Ad' => 'High Compliance',
        'B' => 'Flat Tympanogram',
        'C' => 'Normal Compliance with Reduced Middle Ear Pressure Suggesting ETD',
        'Cs' => 'Low Compliance with Reduced Middle Ear Pressure Suggesting ETD',
    ];

    /** Below this compliance (ml) the tympanogram is flat, at any age. */
    public const FLAT = 0.1;

    public static function classify(?int $pressure, ?float $compliance, ?int $ageYears, int $probeHz = 226): ?string
    {
        if ($probeHz !== 226 || $compliance === null) {
            return null;
        }

        if ($compliance < self::FLAT || $pressure === null) {
            return 'B';
        }

        ['pressure' => [$lowest], 'compliance' => [$low, $high]] = TympRanges::normal($ageYears);

        if ($pressure < $lowest) {
            return $compliance < $low ? 'Cs' : 'C';
        }

        if ($compliance < $low) {
            return 'As';
        }

        if ($compliance > $high) {
            return 'Ad';
        }

        return 'A';
    }

    /**
     * The clinic's text for a type, as printed on reports. A flat tympanogram
     * suggests a cause only when the ear canal volume supports it. Pressure above
     * the normal range has no type of its own, and Type C can come with a high
     * compliance: the text says so. The limits are for a 226 Hz probe.
     */
    public static function describe(string $type, ?float $volume = null, ?int $ageYears = null, int $probeHz = 226, ?int $pressure = null, ?float $compliance = null): string
    {
        $text = self::TYPES[$type] ?? "Type {$type}";

        if ($probeHz !== 226) {
            return $text;
        }

        $normal = TympRanges::normal($ageYears);

        if (in_array($type, ['A', 'As', 'Ad'], true) && $pressure > $normal['pressure'][1]) {
            return ($type === 'A' ? 'Type A' : $text).' with Elevated Positive Pressure';
        }

        if ($type === 'C' && $compliance > $normal['compliance'][1]) {
            return str_replace('Normal Compliance', 'High Compliance', $text);
        }

        if ($type !== 'B' || $volume === null) {
            return $text;
        }

        [$low, $high] = $normal['volume'];

        return $text.match (true) {
            $volume > $high => ' with Large Ear Canal Volume Suggesting T.M Perforation',
            $volume < $low => ' with Reduced ECV Suggesting Wax',
            default => ' with Normal Ear Canal Volume Suggesting OME',
        };
    }
}
