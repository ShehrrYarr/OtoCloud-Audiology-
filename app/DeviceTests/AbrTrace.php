<?php

namespace App\DeviceTests;

/** One ABR curve at one level, with the marks as they stand after review. */
final class AbrTrace
{
    public const WAVES = ['I', 'III', 'V', 'SN10'];

    public const STATUSES = ['seen' => 'Seen', 'doubtful' => 'Doubtful', 'none' => 'No response'];

    public readonly int $level;

    public readonly bool $hidden;

    /** How many times as tall as the others this curve is drawn. Never changes a measured value. */
    public readonly float $stretch;

    /** Was wave V there? Null until someone looked. */
    public readonly ?string $status;

    /** @var array<string, array{ms: float, confirmed: bool}> by wave */
    public readonly array $marks;

    /** @param  array  $review  this trace's part of review_json */
    public function __construct(
        public readonly int $index,
        private readonly array $data,
        array $review,
        private readonly float $samplesPerMs,
    ) {
        $this->level = (int) $data['level'];
        $this->hidden = (bool) ($review['hidden'] ?? false);
        $this->stretch = (float) ($review['height'] ?? 1);

        $marks = [];
        foreach ($data['marks'] as $mark) {
            // What the device suggested counts only after someone looked at it.
            $marks[$mark['wave']] = ['ms' => (float) $mark['ms'], 'confirmed' => $mark['placed_by'] === 'user'];
        }
        foreach ($review['marks'] ?? [] as $wave => $ms) {
            $marks[$wave] = $ms === null ? null : ['ms' => (float) $ms, 'confirmed' => true];
        }
        $marks = array_filter($marks);

        $status = $review['status'] ?? null;
        if ($status !== null && isset($marks['V'])) {
            $marks['V']['confirmed'] = true;
        }
        $this->status = $status ?? (($marks['V']['confirmed'] ?? false) ? 'seen' : null);
        if ($this->status === 'none') {
            unset($marks['V']);
        }
        $this->marks = array_merge(array_intersect_key(array_flip(self::WAVES), $marks), $marks);
    }

    /** Wave time in ms, for confirmed marks only. */
    public function ms(string $wave): ?float
    {
        $mark = $this->marks[$wave] ?? null;

        return $mark && $mark['confirmed'] ? $this->sample($mark['ms']) / $this->samplesPerMs : null;
    }

    /** Time between two waves, e.g. I and V. */
    public function between(string $first, string $second): ?float
    {
        [$a, $b] = [$this->ms($first), $this->ms($second)];

        return $a !== null && $b !== null ? $b - $a : null;
    }

    /**
     * Height in µV, from the wave to the lowest point in the 2 ms after it. Agrees with the
     * numbers PATH's Mira prints: smoothed over three samples, the third decimal cut off.
     */
    public function height(string $wave): ?float
    {
        if ($this->ms($wave) === null) {
            return null;
        }
        $samples = $this->data['samples'];
        $last = count($samples) - 1;
        $at = min($last, $this->sample($this->marks[$wave]['ms']));
        $smooth = fn (int $i) => ($samples[max(0, $i - 1)] + $samples[$i] + $samples[min($last, $i + 1)]) / 3;
        $top = max(array_map($smooth, range(max(0, $at - 2), min($last, $at + 2))));
        $bottom = min(array_map($smooth, range($at, min($last, $at + (int) round(2 * $this->samplesPerMs)))));

        return floor(round(($top - $bottom) * $this->data['scale'], 6)) / 1000;
    }

    /** "6.31 / 0.307" */
    public function waveText(string $wave): ?string
    {
        $ms = $this->ms($wave);

        return $ms === null ? null : number_format($ms, 2).' / '.number_format($this->height($wave), 3);
    }

    /** @return list<float> nanovolt around the curve's own average, up to the given number of samples */
    public function curve(int $samples): array
    {
        $values = $this->data['samples'];
        $mean = array_sum($values) / max(1, count($values));

        return array_map(fn ($v) => ($v - $mean) * $this->data['scale'], array_slice($values, 0, $samples));
    }

    /** The highest point between two times, where a new mark starts. */
    public function peak(float $fromMs, float $toMs): float
    {
        $window = array_slice($this->data['samples'], $this->sample($fromMs), max(1, $this->sample($toMs) - $this->sample($fromMs) + 1), true);

        return ($window === [] ? $this->sample($fromMs) : array_search(max($window), $window, true)) / $this->samplesPerMs;
    }

    /** "4.9 kΩ" for the white or red electrode */
    public function impedance(int $electrode): ?string
    {
        $value = $this->data['impedances'][$electrode] ?? null;

        return $value === null ? null : number_format($value / 10, 1).' kΩ';
    }

    public function frames(): int
    {
        return (int) $this->data['frames'];
    }

    public function rejected(): int
    {
        return (int) $this->data['rejected_frames'];
    }

    public function noise(): int
    {
        return (int) $this->data['residual_noise'];
    }

    private function sample(float $ms): int
    {
        return (int) round($ms * $this->samplesPerMs);
    }
}
