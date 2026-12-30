<?php

namespace App\DeviceTests;

use App\Models\DeviceTest;
use App\Models\Lab;
use Illuminate\Support\Facades\DB;

/** Saves what the audiologist decides about a device test. The measurement itself is never changed. */
class DeviceTestReview
{
    private const ZOOM = [0.5, 0.65, 0.8, 1, 1.25, 1.6, 2, 2.5, 3.2, 4];

    /** Puts a wave mark at a time, or removes it (null). Marking wave V also says that it was seen. */
    public function mark(DeviceTest $test, int $trace, string $wave, ?float $ms): void
    {
        abort_unless(in_array($wave, AbrTrace::WAVES, true), 400);
        $reading = new AbrReading($test);
        $before = $reading->trace($trace);
        $perMs = $reading->samplesPerMs();
        $ms = $ms === null ? null : round(min($reading->windowMs() - 1 / $perMs, max(0, $ms)) * $perMs) / $perMs;

        $this->change($test, function (array $review) use ($trace, $wave, $ms, $before) {
            $review['traces'][$trace]['marks'][$wave] = $ms;
            // A doubtful wave that is only moved stays doubtful.
            if ($wave === 'V' && ! ($before->status === 'doubtful' && isset($before->marks['V']) && $ms !== null)) {
                unset($review['traces'][$trace]['status']);
            }

            return $review;
        });
    }

    public function status(DeviceTest $test, int $trace, ?string $status): void
    {
        abort_unless($status === null || isset(AbrTrace::STATUSES[$status]), 400);
        (new AbrReading($test))->trace($trace);

        $this->change($test, function (array $review) use ($trace, $status) {
            $review['traces'][$trace]['status'] = $status;

            return $review;
        });
    }

    public function show(DeviceTest $test, int $trace, bool $shown): void
    {
        (new AbrReading($test))->trace($trace);

        $this->change($test, function (array $review) use ($trace, $shown) {
            $review['traces'][$trace]['hidden'] = $shown ? null : true;

            return $review;
        });
    }

    /** Back to the marks that came from the Sentiero. */
    public function resetMarks(DeviceTest $test): void
    {
        $this->change($test, function (array $review) {
            foreach ($review['traces'] ?? [] as $i => $trace) {
                unset($review['traces'][$i]['marks'], $review['traces'][$i]['status']);
            }

            return $review;
        });
    }

    /** Click or Chirp. Remembered: from now on the device's code means this in the whole lab. */
    public function stimulus(DeviceTest $test, string $stimulus): void
    {
        abort_unless(isset(AbrReading::STIMULI[$stimulus]), 400);
        $code = (new AbrReading($test))->stimulusCode();
        $this->set($test, 'stimulus', $stimulus);

        // Read fresh: these settings also hold everything else the lab chose.
        $lab = Lab::findOrFail($test->lab_id);
        $settings = $lab->settings_json ?? [];
        $known = $settings['abr']['stimuli'][$code] ?? null;
        if (($known['value'] ?? AbrReading::defaultStimulus($code)) !== $stimulus) {
            // Only from this test on, so that reports already handed out stay the same.
            $settings['abr']['stimuli'][$code] = ['value' => $stimulus, 'since' => $test->tested_at->toDateTimeString()];
            $lab->update(['settings_json' => $settings]);
        }
    }

    public function zoom(DeviceTest $test, int $steps): void
    {
        $now = array_search((new AbrReading($test))->zoom(), self::ZOOM);
        $this->set($test, 'zoom', self::ZOOM[max(0, min(count(self::ZOOM) - 1, ($now === false ? 3 : $now) + $steps))]);
    }

    /** Any single value of the review; null removes it. */
    public function set(DeviceTest $test, string $key, mixed $value): void
    {
        $this->change($test, fn (array $review) => [...$review, $key => $value]);
    }

    /** Which test of an ear is printed: a test, or null for none. The newest one needs no choice, so later tests take its place. */
    public function choose(DeviceResults $results, string $kind, string $ear, ?DeviceTest $chosen): void
    {
        DB::transaction(function () use ($results, $kind, $ear, $chosen) {
            foreach ($results->tests($kind, $ear) as $i => $test) {
                $this->set($test, 'print', match (true) {
                    $chosen === null => false,
                    $i === 0 => $test->is($chosen) ? null : false,
                    default => $test->is($chosen) ? true : null,
                });
            }
        });
    }

    private function change(DeviceTest $test, callable $change): void
    {
        DB::transaction(function () use ($test, $change) {
            $fresh = DeviceTest::whereKey($test->id)->lockForUpdate()->firstOrFail();
            $review = $this->clean($change($fresh->review_json ?? []));
            $fresh->update(['review_json' => $review ?: null]);
            $test->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /** Leaves out what says nothing. A removed mark (null) does say something. */
    private function clean(array $review): array
    {
        foreach ($review['traces'] ?? [] as $i => $trace) {
            $trace = array_filter($trace, fn ($v) => $v !== null && $v !== []);
            if ($trace === []) {
                unset($review['traces'][$i]);
            } else {
                $review['traces'][$i] = $trace;
            }
        }

        return array_filter($review, fn ($v) => $v !== null && $v !== []);
    }
}
