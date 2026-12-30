<?php

namespace App\Support\Demo;

use App\DeviceTests\DeviceTestRules;
use App\Models\AudiologySession;
use App\Models\DeviceTest;
use Illuminate\Support\Str;

/**
 * Invented Sentiero tests for the demo lab. The curves are calculated here (waves plus
 * noise); no real measurement is used. The same input always gives the same curve.
 */
final class DemoDeviceTests
{
    private const PER_MS = 16;

    /** Typical times and heights (ms, nV) of a loud chirp in a baby of a few months. */
    private const WAVES = ['I' => [2.1, 110], 'III' => [4.9, 150], 'V' => [6.9, 330]];

    private int $seed;

    /**
     * @param  array<string, list<array{0: int, 1: ?float, 2?: string}>>  $ears  ear => [level, wave V in ms (null = none), 'V' | 'all' | 'suggested']
     */
    public function abr(AudiologySession $session, array $ears, array $review = []): void
    {
        foreach (array_keys($ears) as $n => $ear) {
            $traces = [];
            foreach ($ears[$ear] as [$level, $v, $marked]) {
                $traces[] = $this->trace($level, $v, $marked, crc32("{$ear}{$level}"));
            }
            $this->store($session, 'abr', $ear, $n, ['result_code' => 30719, 'preset' => '', 'abr' => $this->abrSettings(3000, $traces)], $review[$ear] ?? null);
        }
    }

    /** @param  array<string, bool>  $passed  by ear */
    public function quickAbr(AudiologySession $session, array $passed): void
    {
        foreach (array_keys($passed) as $n => $ear) {
            $trace = $this->trace(35, $passed[$ear] ? 8.6 : null, 'none', crc32("quick{$ear}"));
            $this->store($session, 'quick_abr', $ear, 4 + $n, ['result_code' => $passed[$ear] ? 13175 : 30583, 'preset' => '35dB', 'abr' => $this->abrSettings(6000, [$trace])],
                $passed[$ear] ? null : ['result' => 'refer']);
        }
    }

    /** @param  array<string, bool>  $passed  by ear */
    public function teoae(AudiologySession $session, array $passed): void
    {
        foreach (array_keys($passed) as $n => $ear) {
            $this->seed = crc32("teoae{$ear}{$session->patient_id}");
            $response = $passed[$ear] ? 1 : 0.12;
            $signal = $noise = $a = $b = [];
            for ($i = 0; $i < 64; $i++) {
                $hz = $i * 125;
                $floor = max(4, 31 - abs($hz - 1000) / 180) + 5 * $this->random();
                $noise[] = (int) round($i === 0 ? 0 : $floor);
                $signal[] = (int) round($i === 0 ? 0 : max($floor * (0.8 + 0.2 * $this->random()), $response * 46 * exp(-(($hz - 1900) / 1300) ** 2) + 4 * $this->random()));
            }
            for ($i = 0; $i < 208; $i++) {
                $ms = $i / self::PER_MS;
                // High pitches come back first, low ones last.
                $echo = $ms < 3 ? 0 : $response * 70 * exp(-(($ms - 6.2) / 3.4) ** 2) * sin(2 * M_PI * (3.4 * $ms - 0.13 * $ms ** 2) + ($ear === 'left' ? 1 : 0));
                $a[] = (int) round($ms < 3 ? 0 : $echo + 7 * $this->random());
                $b[] = (int) round($ms < 3 ? 0 : $echo + 7 * $this->random());
            }
            $this->store($session, 'teoae', $ear, 8 + $n, ['result_code' => $passed[$ear] ? 13175 : 30583, 'preset' => '', 'teoae' => [
                'sample_rate' => self::PER_MS * 1000, 'bin_hz' => 125, 'waves' => [['scale' => 0.5, 'samples' => $a], ['scale' => 0.5, 'samples' => $b]],
                'signal_bins' => $signal, 'noise_bins' => $noise, 'artefact' => 1, 'stability' => $passed[$ear] ? 97 : 88, 'frames' => 600, 'signal' => 12, 'noise' => 5,
            ]], $passed[$ear] ? null : ['result' => 'refer']);
        }
    }

    private function trace(int $level, ?float $v, string $marked, int $seed): array
    {
        $this->seed = $seed;
        $strength = max(0.25, min(1, ($level - 5) / 80));
        $curve = $phases = [];
        for ($k = 0; $k < 9; $k++) {
            $phases[] = [0.12 + 0.11 * $k + 0.03 * $this->random(), 2 * M_PI * $this->random()];
        }
        for ($i = 0; $i < 256; $i++) {
            $ms = $i / self::PER_MS;
            $y = array_sum(array_map(fn ($p) => 9 * sin(2 * M_PI * $p[0] * $ms + $p[1]), $phases));
            foreach ($v === null ? [] : self::WAVES as $wave => [$usual, $height]) {
                if ($wave === 'V' || $strength > 0.45) {
                    $at = $wave === 'V' ? $v : $usual + ($v - self::WAVES['V'][0]) * 0.9;
                    $y += $height * $strength * (exp(-(($ms - $at) / 0.42) ** 2) - ($wave === 'V' ? 0.7 : 0.4) * exp(-(($ms - $at - 1.3) / 0.75) ** 2));
                }
            }
            $curve[] = $y;
        }
        $scale = round(max(array_map('abs', $curve)) / 120, 4);
        $samples = array_map(fn ($y) => (int) round($y / $scale), $curve);

        $marks = [];
        foreach ($v === null || $marked === 'none' ? [] : ($marked === 'all' ? ['I', 'III', 'V'] : ['V']) as $wave) {
            $near = $wave === 'V' ? $v : self::WAVES[$wave][0] + ($v - self::WAVES['V'][0]) * 0.9;
            $window = array_slice($samples, (int) (($near - 0.4) * self::PER_MS), 13, true);
            $marks[] = ['wave' => $wave, 'ms' => round(array_search(max($window), $window, true) / self::PER_MS, 1), 'placed_by' => $marked === 'suggested' ? 'device' : 'user'];
        }

        return ['level' => $level, 'masking' => 0, 'frames' => 1500 + $seed % 1500, 'rejected_frames' => $seed % 7, 'impedances' => [18 + $seed % 9, 16 + $seed % 7],
            'residual_noise' => 18 + $seed % 14, 'scale' => $scale, 'samples' => $samples, 'marks' => $marks];
    }

    private function abrSettings(int $frames, array $traces): array
    {
        return ['sample_rate' => self::PER_MS * 1000, 'plot_end' => 240, 'rate_hz' => 20.1, 'stimulus_code' => 101, 'polarity_code' => 2, 'max_frames' => $frames, 'traces' => $traces];
    }

    private function store(AudiologySession $session, string $type, string $ear, int $slot, array $payload, ?array $review): void
    {
        $payload = ['duration_s' => 240, ...$payload, 'device' => ['model' => 'Sentiero Advanced', 'firmware' => 'Demo', 'serial' => '0000000']];
        $at = $session->session_datetime->copy()->addMinutes(5 + 6 * $slot);
        $id = (string) Str::uuid();
        $person = ['number' => $session->patient->person_id, 'first_name' => $session->patient->first_name, 'last_name' => $session->patient->last_name, 'birth_date' => $session->patient->birth_date->toDateString()];
        // Held to the same rules as a test from a real device.
        DeviceTestRules::check([...$payload, 'id' => $id, 'type' => $type, 'ear' => $ear, 'tested_at' => $at->format('Y-m-d\TH:i:s'), 'patient' => $person])
            ?? throw new \LogicException("The demo's {$type} test isn't valid.");

        DeviceTest::create([
            'device_test_id' => $id, 'type' => $type, 'ear' => $ear, 'tested_at' => $at,
            'patient_number' => $person['number'], 'patient_name' => $session->patient->full_name, 'patient_birth_date' => $person['birth_date'],
            'payload_json' => $payload, 'review_json' => $review, 'patient_id' => $session->patient_id, 'audiology_session_id' => $session->id,
            'filed_by' => 'auto', 'filed_at' => $at,
        ]);
    }

    /** -1 to 1, the same every time. */
    private function random(): float
    {
        $this->seed = ($this->seed * 1103515245 + 12345) & 0x7FFFFFFF;

        return $this->seed / 0x3FFFFFFF - 1;
    }
}
