<?php

namespace App\DeviceTests;

use App\Audiology\AbrNorms;
use App\Models\DeviceTest;

/** One ear's ABR as it is shown and printed: the measurement plus the audiologist's review. */
final class AbrReading
{
    public const STIMULI = ['click' => 'Click', 'chirp' => 'Chirp'];

    /** Seen beside the same tests in PATH's Mira. Click is very likely, not proven. */
    private const STIMULUS_CODES = [100 => 'click', 101 => 'chirp'];

    private const POLARITIES = [1 => 'Rarefaction', 2 => 'Alternating'];

    /** Where a wave usually is when no normal range is published, in ms. */
    private const USUAL = ['I' => [1, 3], 'III' => [3, 5.5], 'V' => [5, 8.5], 'SN10' => [8, 12]];

    private array $abr;

    private array $review;

    /** @var list<AbrTrace> loudest first, repeats of a level in the order they were measured */
    private array $traces;

    /** @param  array<int, array{value: string, since: string}>  $stimuli  the lab's own words for the device's stimulus codes */
    public function __construct(public readonly DeviceTest $test, private array $stimuli = [])
    {
        $this->abr = $test->payload_json['abr'];
        $this->review = $test->review_json ?? [];
        $traces = array_map(fn (array $trace, int $i) => new AbrTrace($i, $trace, $this->review['traces'][$i] ?? [], $this->samplesPerMs()), $this->abr['traces'], array_keys($this->abr['traces']));
        usort($traces, fn (AbrTrace $a, AbrTrace $b) => [$b->level, $a->index] <=> [$a->level, $b->index]);
        $this->traces = $traces;
    }

    /** @return list<AbrTrace> */
    public function traces(): array
    {
        return $this->traces;
    }

    /** @return list<AbrTrace> the curves that are ticked: only these are drawn, counted and printed */
    public function shown(): array
    {
        return array_values(array_filter($this->traces, fn (AbrTrace $t) => ! $t->hidden));
    }

    public function trace(int $index): AbrTrace
    {
        return collect($this->traces)->firstWhere('index', $index) ?? abort(404);
    }

    public function isQuick(): bool
    {
        return $this->test->type === 'quick_abr';
    }

    /** 'click', 'chirp' or null when the device's code is unknown and nobody chose yet. */
    public function stimulus(): ?string
    {
        if (isset($this->review['stimulus'])) {
            return $this->review['stimulus'];
        }
        $code = $this->stimulusCode();
        $own = $this->stimuli[$code] ?? null;

        return $own && $this->test->tested_at->gte($own['since']) ? $own['value'] : self::defaultStimulus($code);
    }

    public static function defaultStimulus(int $code): ?string
    {
        return self::STIMULUS_CODES[$code] ?? null;
    }

    public function stimulusCode(): int
    {
        return (int) $this->abr['stimulus_code'];
    }

    public function polarity(): ?string
    {
        return self::POLARITIES[(int) $this->abr['polarity_code']] ?? null;
    }

    public function rate(): float
    {
        return (float) $this->abr['rate_hz'];
    }

    public function samplesPerMs(): float
    {
        return $this->abr['sample_rate'] / 1000;
    }

    /** Samples to draw. */
    public function window(): int
    {
        return $this->abr['plot_end'] ?: max(array_map(fn ($t) => count($t['samples']), $this->abr['traces']));
    }

    public function windowMs(): float
    {
        return $this->window() / $this->samplesPerMs();
    }

    public function ageGroup(): string
    {
        return $this->review['age'] ?? AbrNorms::ageGroup($this->test->patient?->birth_date ?? $this->test->patient_birth_date, $this->test->tested_at);
    }

    /** @return array{0: float, 1: float}|null */
    public function normal(string $wave, int $level): ?array
    {
        return $this->stimulus() ? AbrNorms::range($this->stimulus(), $wave, $level, $this->ageGroup(), $this->rate()) : null;
    }

    /** Where to start a new mark: the highest point of the time in which this wave is expected. */
    public function expected(int $trace, string $wave): float
    {
        $trace = $this->trace($trace);

        return $trace->peak(...($this->normal($wave, $trace->level) ?? self::USUAL[$wave]));
    }

    /** How tall the curves are drawn, 1 = automatic. */
    public function zoom(): float
    {
        return (float) ($this->review['zoom'] ?? 1);
    }

    /** pass, refer, incomplete or null: only the quick test has a result of its own. */
    public function result(): ?string
    {
        return $this->isQuick() ? $this->test->result() : null;
    }

    /**
     * The lowest levels with a certain and with a doubtful wave V.
     *
     * @return array{seen: ?int, doubtful: ?int, none: bool} none: every shown curve was marked "No response"
     */
    public function threshold(): array
    {
        $levels = fn (string $status) => collect($this->shown())->where('status', $status)->pluck('level');
        $seen = $levels('seen')->min();
        $doubtful = $levels('doubtful')->min();

        return [
            'seen' => $seen,
            'doubtful' => $doubtful !== null && ($seen === null || $doubtful < $seen) ? $doubtful : null,
            'none' => $this->shown() !== [] && $levels('none')->count() === count($this->shown()),
        ];
    }

    /** "1800–3000" */
    public function averages(): string
    {
        $frames = array_map(fn (AbrTrace $t) => $t->frames(), $this->shown() ?: $this->traces);

        return implode('–', array_unique([min($frames), max($frames)]));
    }

    /** Curve for comparing with the other ear: the last repeat at this level. */
    public function atLevel(int $level): ?AbrTrace
    {
        return collect($this->shown())->where('level', $level)->last();
    }
}
