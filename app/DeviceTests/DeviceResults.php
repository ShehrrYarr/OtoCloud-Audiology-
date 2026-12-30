<?php

namespace App\DeviceTests;

use App\Models\AudiologySession;
use App\Models\DeviceTest;
use App\Models\Lab;
use Illuminate\Support\Collection;

/** The Sentiero's tests of one session, and which of them is printed for each ear. */
final class DeviceResults
{
    public const KINDS = ['abr' => ['abr', 'quick_abr'], 'oae' => ['teoae']];

    /** @param  Collection<int, DeviceTest>  $tests */
    public function __construct(private Collection $tests, private ?Lab $lab = null) {}

    public static function forSession(AudiologySession $session, ?Lab $lab = null): self
    {
        $session->loadMissing('deviceTests.patient');

        return new self($session->deviceTests, $lab ?? $session->lab);
    }

    public function isEmpty(): bool
    {
        return $this->tests->isEmpty();
    }

    public function has(string $kind): bool
    {
        return $this->tests->contains(fn (DeviceTest $t) => in_array($t->type, self::KINDS[$kind], true));
    }

    /** @return Collection<int, DeviceTest> newest first */
    public function tests(string $kind, string $ear): Collection
    {
        return $this->tests->filter(fn (DeviceTest $t) => $t->ear === $ear && in_array($t->type, self::KINDS[$kind], true))
            ->sortBy([['tested_at', 'desc'], ['id', 'desc']])->values();
    }

    /** The test someone picked, otherwise the newest one that wasn't set aside. */
    public function printed(string $kind, string $ear): ?DeviceTest
    {
        $tests = $this->tests($kind, $ear);

        return $tests->first(fn (DeviceTest $t) => ($t->review_json['print'] ?? null) === true)
            ?? $tests->first(fn (DeviceTest $t) => ($t->review_json['print'] ?? null) !== false);
    }

    /** @return array<string, DeviceTest> by ear; empty when this kind isn't printed at all */
    public function printedByEar(string $kind): array
    {
        return array_filter(['right' => $this->printed($kind, 'right'), 'left' => $this->printed($kind, 'left')]);
    }

    /** @return array<string, AbrReading> by ear */
    public function abr(): array
    {
        return array_map(fn (DeviceTest $test) => $this->reading($test), $this->printedByEar('abr'));
    }

    public function reading(DeviceTest $test): AbrReading
    {
        return new AbrReading($test, (array) $this->lab?->setting('abr.stimuli', []));
    }
}
