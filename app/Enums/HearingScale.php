<?php

namespace App\Enums;

use App\Models\Lab;
use App\Models\User;

/**
 * Hearing-loss classification used to grade the air conduction thresholds and to
 * draw the "Severity areas" overlay. Each scale averages its own frequencies.
 *
 * - Clinic: the clinics' own degrees. Not the average but every threshold from
 *   250 Hz to 4 kHz counts, from the mildest to the worst: "Mild to moderate".
 * - BSA: British Society of Audiology, Recommended Procedure (2018).
 * - WHO: World Report on Hearing (2021).
 * - ASHA: Clark (1981), as published by ASHA, averaged over four frequencies.
 */
enum HearingScale: string
{
    case Clinic = 'clinic';
    case Bsa = 'bsa';
    case Who = 'who';
    case Asha = 'asha';

    public const DEFAULT = self::Clinic;

    public function label(): string
    {
        return match ($this) {
            self::Clinic => 'Clinic',
            self::Bsa => 'BSA',
            self::Who => 'WHO',
            self::Asha => 'ASHA',
        };
    }

    public function fullName(): string
    {
        return match ($this) {
            self::Clinic => 'Degrees from the mildest to the worst threshold',
            self::Bsa => 'British Society of Audiology (2018)',
            self::Who => 'World Health Organization (2021)',
            self::Asha => 'American Speech-Language-Hearing Association (Clark, 1981)',
        };
    }

    /** @return list<int> Frequencies averaged for the PTA. */
    public function frequencies(): array
    {
        return match ($this) {
            self::Clinic, self::Bsa => [250, 500, 1000, 2000, 4000],
            self::Who, self::Asha => [500, 1000, 2000, 4000],
        };
    }

    /** "0.25–4k" for compact badges, or "0.25–4 kHz" when $long. */
    public function rangeLabel(bool $long = false): string
    {
        $khz = fn (int $hz) => rtrim(rtrim(number_format($hz / 1000, 2, '.', ''), '0'), '.');
        $f = $this->frequencies();

        return $khz($f[0]).'–'.$khz(end($f)).($long ? ' kHz' : 'k');
    }

    /**
     * Grades from best to worst: [upper bound, label, short label, Bootstrap tone].
     * WHO bounds are exclusive ("< 20"), the others inclusive ("≤ 20").
     *
     * @return list<array{0: int, 1: string, 2: string, 3: string}>
     */
    public function grades(): array
    {
        return match ($this) {
            self::Clinic => [
                [25, 'Normal hearing', 'Normal', 'success'],
                [40, 'Mild', 'Mild', 'info'],
                [55, 'Moderate', 'Moderate', 'warning'],
                [70, 'Moderately severe', 'Mod. severe', 'orange'],
                [90, 'Severe', 'Severe', 'danger'],
                [PHP_INT_MAX, 'Profound', 'Profound', 'dark'],
            ],
            self::Bsa => [
                [20, 'Normal hearing', 'Normal', 'success'],
                [40, 'Mild', 'Mild', 'info'],
                [70, 'Moderate', 'Moderate', 'warning'],
                [95, 'Severe', 'Severe', 'danger'],
                [PHP_INT_MAX, 'Profound', 'Profound', 'dark'],
            ],
            self::Who => [
                [20, 'Normal hearing', 'Normal', 'success'],
                [35, 'Mild', 'Mild', 'info'],
                [50, 'Moderate', 'Moderate', 'warning'],
                [65, 'Moderately severe', 'Mod. severe', 'orange'],
                [80, 'Severe', 'Severe', 'danger'],
                [95, 'Profound', 'Profound', 'danger'],
                [PHP_INT_MAX, 'Complete or total', 'Complete', 'dark'],
            ],
            self::Asha => [
                [15, 'Normal hearing', 'Normal', 'success'],
                [25, 'Slight', 'Slight', 'info'],
                [40, 'Mild', 'Mild', 'info'],
                [55, 'Moderate', 'Moderate', 'warning'],
                [70, 'Moderately severe', 'Mod. severe', 'orange'],
                [90, 'Severe', 'Severe', 'danger'],
                [PHP_INT_MAX, 'Profound', 'Profound', 'dark'],
            ],
        };
    }

    /** Whether the degree comes from the mildest to the worst threshold instead of the average. */
    public function usesRange(): bool
    {
        return $this === self::Clinic;
    }

    /**
     * The degree of raised thresholds, from the mildest to the worst: "Mild to moderate".
     *
     * @param  non-empty-array<int>  $levels
     * @return array{0: string, 1: string} [label, tone of the worst]
     */
    public function degree(array $levels): array
    {
        $from = $this->grade(min($levels))[0];
        [$to, $tone] = $this->grade(max($levels));
        $moderate = array_filter($levels, fn (int $db) => $this->grade($db)[0] === 'Moderate') !== [];

        $label = match ([$from, $to]) {
            [$from, $from] => $from,
            ['Mild', 'Moderately severe'] => $moderate ? 'Mild to moderate to moderately severe' : 'Mild to moderately severe',
            ['Mild', 'Severe'] => 'Mild to moderate to severe',
            ['Mild', 'Profound'] => 'Mild to moderately severe to profound',
            ['Moderate', 'Profound'] => 'Moderate to severe to profound',
            default => $from.' to '.lcfirst($to),
        };

        return [$label, $tone];
    }

    public function inclusiveBounds(): bool
    {
        return $this !== self::Who;
    }

    /** @return array{0: string, 1: string} [label, tone] */
    public function grade(float $pta): array
    {
        foreach ($this->grades() as [$upper, $label, , $tone]) {
            if ($this->inclusiveBounds() ? $pta <= $upper : $pta < $upper) {
                return [$label, $tone];
            }
        }

        return [$label, $tone];
    }

    public function isNormal(float $db): bool
    {
        return $this->grade($db)[0] === $this->grades()[0][1];
    }

    /** Chart bands from -10 to 120 dB HL: list of [from, to, short label, full label]. */
    public function bands(int $min = -10, int $max = 120): array
    {
        $bands = [];
        $from = $min;

        foreach ($this->grades() as [$upper, $label, $short]) {
            $to = min($upper, $max);
            if ($to > $from) {
                $bands[] = [$from, $to, $short, $label];
            }
            $from = $to;
        }

        return $bands;
    }

    /** The lab's default scale (Lab settings), Clinic when unset. */
    public static function forLab(?Lab $lab): self
    {
        return self::tryFrom((string) $lab?->setting('audiogram.hearing_scale')) ?? self::DEFAULT;
    }

    /** What this user sees on the AUD screen: their own choice, else the lab's default. */
    public static function forUser(?User $user): self
    {
        return self::tryFrom((string) $user?->hearing_scale) ?? self::forLab($user?->lab);
    }

    /** Report block option: 'lab' (lab default) or a scale value. */
    public static function resolve(?string $value, ?Lab $lab): self
    {
        return self::tryFrom((string) $value) ?? self::forLab($lab);
    }

    /** @return array<string, string> value => "BSA — British Society of Audiology (2018)" */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label().' — '.$s->fullName()])->all();
    }
}
