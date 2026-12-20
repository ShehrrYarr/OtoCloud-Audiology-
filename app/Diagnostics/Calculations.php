<?php

namespace App\Diagnostics;

/**
 * Derived values for the extended tests (shown read-only in forms and printed
 * in reports). Interpretations are informational helpers, never a diagnosis.
 */
final class Calculations
{
    public const DEFAULT_SNR_CRITERION = 6;

    /**
     * Value of a computed cell or field.
     *
     * @param  array  $row  the grid/list row (or the whole payload for fields)
     * @param  array  $data  the whole module payload
     */
    public static function compute(string $fn, array $row, array $data): int|float|string|null
    {
        return match ($fn) {
            'mld' => self::difference($data['so_no'] ?? null, $data['spi_no'] ?? null),
            'sisi_score' => self::number($row['heard'] ?? null) === null ? null : (int) round(self::number($row['heard']) * 5),
            'sisi_result' => self::sisiResult(self::compute('sisi_score', $row, $data)),
            'snr_loss' => self::number($row['correct'] ?? null) === null ? null : round(25.5 - self::number($row['correct']), 1),
            'snr' => self::difference($row['dp'] ?? $row['oae'] ?? null, $row['noise'] ?? null),
            'band_pass' => self::bandPass($row, $data),
            default => null,
        };
    }

    public static function sisiResult(?int $score): ?string
    {
        return match (true) {
            $score === null => null,
            $score >= 70 => 'Positive',
            $score <= 30 => 'Negative',
            default => 'Questionable',
        };
    }

    public static function quickSinDegree(float $snrLoss): string
    {
        return match (true) {
            $snrLoss <= 3 => 'Normal / near-normal',
            $snrLoss <= 7 => 'Mild SNR loss',
            $snrLoss <= 15 => 'Moderate SNR loss',
            default => 'Severe SNR loss',
        };
    }

    /**
     * Module-level summary lines: [label, value, tone].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function summary(string $module, array $data): array
    {
        return match (Catalog::get($module)['summary'] ?? null) {
            'quicksin' => self::quickSinSummary($data),
            'oae_bands' => self::bandSummary($data),
            default => [],
        };
    }

    private static function quickSinSummary(array $data): array
    {
        $losses = collect($data['lists'] ?? [])
            ->map(fn ($row) => self::compute('snr_loss', $row, $data))
            ->filter(fn ($v) => $v !== null);

        if ($losses->isEmpty()) {
            return [];
        }

        $average = round($losses->avg(), 1);

        return [['Average SNR loss ('.$losses->count().' '.str('list')->plural($losses->count()).')', $average.' dB — '.self::quickSinDegree($average), $average <= 3 ? 'success' : ($average <= 7 ? 'warning' : 'danger')]];
    }

    private static function bandSummary(array $data): array
    {
        $lines = [];

        foreach (Catalog::EARS as $ear => $label) {
            $bands = collect($data['bands'][$ear] ?? [])
                ->map(fn ($row) => self::bandPass($row, $data))
                ->filter(fn ($v) => $v !== null);

            if ($bands->isNotEmpty()) {
                $passed = $bands->filter(fn ($v) => $v === 'Yes')->count();
                $lines[] = ["{$label}: bands with SNR ≥ ".self::criterion($data).' dB', "{$passed} of {$bands->count()}", $passed === $bands->count() ? 'success' : ($passed === 0 ? 'danger' : 'warning')];
            }
        }

        return $lines;
    }

    private static function bandPass(array $row, array $data): ?string
    {
        $snr = self::compute('snr', $row, $data);

        return $snr === null ? null : ($snr >= self::criterion($data) ? 'Yes' : 'No');
    }

    public static function criterion(array $data): float
    {
        return self::number($data['snr_criterion'] ?? null) ?? self::DEFAULT_SNR_CRITERION;
    }

    private static function difference(mixed $a, mixed $b): ?float
    {
        $a = self::number($a);
        $b = self::number($b);

        return $a === null || $b === null ? null : round($a - $b, 1);
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
