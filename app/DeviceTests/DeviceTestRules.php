<?php

namespace App\DeviceTests;

use App\Models\DeviceTest;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** What a test from the helper app must look like (helper-app/DATA-FORMAT.md). Anything not listed here is dropped. */
class DeviceTestRules
{
    /**
     * @return array<string, mixed>|null the checked test, or null when it is not acceptable
     */
    public static function check(mixed $test): ?array
    {
        if (! is_array($test)) {
            return null;
        }
        $abr = in_array($test['type'] ?? null, ['abr', 'quick_abr'], true);
        $number = ['present', 'integer', 'between:0,65535'];

        $validator = Validator::make($test, [
            'id' => ['required', 'uuid'],
            'type' => ['required', Rule::in(array_keys(DeviceTest::TYPES))],
            'ear' => ['required', 'in:right,left'],
            'tested_at' => ['required', 'date_format:Y-m-d\TH:i:s'],
            'duration_s' => ['present', 'integer', 'between:0,4294967295'],
            'result_code' => $number,
            'preset' => ['present', 'nullable', 'string', 'max:100'],
            'device' => ['required', 'array:model,firmware,serial'],
            'device.*' => ['nullable', 'string', 'max:60'],
            'patient' => ['required', 'array:number,first_name,last_name,birth_date'],
            'patient.number' => ['present', 'nullable', 'string', 'max:40'],
            'patient.first_name' => ['present', 'nullable', 'string', 'max:99'],
            'patient.last_name' => ['present', 'nullable', 'string', 'max:99'],
            'patient.birth_date' => ['present', 'nullable', 'date_format:Y-m-d'],
            ...($abr ? [
                'abr' => ['required', 'array:sample_rate,plot_end,rate_hz,stimulus_code,polarity_code,max_frames,traces'],
                'abr.sample_rate' => ['required', 'integer', 'between:1000,100000'],
                'abr.plot_end' => $number, 'abr.rate_hz' => ['present', 'numeric', 'between:0,20000'],
                'abr.stimulus_code' => $number, 'abr.polarity_code' => $number, 'abr.max_frames' => $number,
                'abr.traces' => ['required', 'array', 'list', 'between:1,16'],
                'abr.traces.*' => ['array:level,masking,frames,rejected_frames,impedances,residual_noise,scale,samples,marks'],
                'abr.traces.*.level' => ['present', 'integer', 'between:0,255'],
                'abr.traces.*.masking' => ['present', 'integer', 'between:0,255'],
                'abr.traces.*.frames' => $number, 'abr.traces.*.rejected_frames' => $number, 'abr.traces.*.residual_noise' => $number,
                'abr.traces.*.impedances' => ['present', self::samples(2, 65535)],
                'abr.traces.*.scale' => ['present', 'numeric'],
                'abr.traces.*.samples' => ['required', self::samples(1024)],
                'abr.traces.*.marks' => ['present', 'array', 'list', 'max:4'],
                'abr.traces.*.marks.*' => ['array:wave,ms,placed_by'],
                'abr.traces.*.marks.*.wave' => ['required', 'in:I,III,V,SN10'],
                'abr.traces.*.marks.*.ms' => ['required', 'numeric', 'between:0,100'],
                'abr.traces.*.marks.*.placed_by' => ['required', 'in:user,device'],
                'moved_marks' => ['sometimes', 'array', 'list', 'max:64', self::movedMarks($test['abr'] ?? null)],
                'moved_marks.*' => ['array:trace,wave,ms'],
                'curve_view' => ['sometimes', 'array:height,traces', self::curveView($test['abr'] ?? null)],
            ] : [
                'teoae' => ['required', 'array:sample_rate,bin_hz,waves,signal_bins,noise_bins,artefact,stability,frames,signal,noise'],
                'teoae.sample_rate' => ['required', 'integer', 'between:1000,100000'],
                'teoae.bin_hz' => ['required', 'integer', 'between:1,1000'],
                'teoae.waves' => ['required', 'array', 'list', 'size:2'],
                'teoae.waves.*' => ['array:scale,samples'],
                'teoae.waves.*.scale' => ['present', 'numeric'],
                'teoae.waves.*.samples' => ['required', self::samples(1024)],
                'teoae.signal_bins' => ['required', self::samples(256)],
                'teoae.noise_bins' => ['required', self::samples(256)],
                'teoae.artefact' => $number, 'teoae.stability' => $number, 'teoae.frames' => $number, 'teoae.signal' => $number, 'teoae.noise' => $number,
            ]),
        ]);

        return $validator->fails() ? null : $validator->validated();
    }

    /** Marks changed in the helper: each wave of each curve at most once, on a measured sample, or null for a removed mark. */
    private static function movedMarks(mixed $abr): Closure
    {
        $abr = is_array($abr) ? $abr : [];

        return function (string $attribute, mixed $value, Closure $fail) use ($abr) {
            $seen = [];
            foreach (is_array($value) ? $value : [] as $mark) {
                ['trace' => $trace, 'wave' => $wave, 'ms' => $ms] = (is_array($mark) ? $mark : []) + ['trace' => null, 'wave' => null, 'ms' => false];
                $samples = is_int($trace) ? ($abr['traces'][$trace]['samples'] ?? null) : null;
                $at = is_int($ms) || is_float($ms) ? $ms * (int) ($abr['sample_rate'] ?? 0) / 1000 : null;
                $onSample = $at !== null && is_array($samples) && $at >= 0 && $at <= count($samples) - 1 && abs($at - round($at)) < 0.001;

                if (! is_array($samples) || ! in_array($wave, AbrTrace::WAVES, true) || isset($seen["{$trace} {$wave}"]) || ! ($ms === null || $onSample)) {
                    $fail('Not a list of moved marks.');

                    return;
                }
                $seen["{$trace} {$wave}"] = true;
            }
        };
    }

    /** Curves removed or drawn at another height in the helper: each curve at most once, and at least one stays. */
    private static function curveView(mixed $abr): Closure
    {
        $curves = is_array($abr) && is_array($abr['traces'] ?? null) ? $abr['traces'] : [];
        $isHeight = fn (mixed $height) => (is_int($height) || is_float($height)) && in_array($height, DeviceTestReview::HEIGHTS);

        return function (string $attribute, mixed $value, Closure $fail) use ($curves, $isHeight) {
            $list = $value['traces'] ?? null;
            $valid = is_array($list) && array_is_list($list) && $isHeight($value['height'] ?? null);
            $seen = [];
            foreach ($valid ? $list : [] as $curve) {
                $trace = $curve['trace'] ?? null;
                if (! is_array($curve) || count($curve) !== 3 || ! is_int($trace) || ! isset($curves[$trace]) || isset($seen[$trace])
                    || ! is_bool($curve['removed'] ?? null) || ! $isHeight($curve['height'] ?? null)) {
                    $valid = false;
                    break;
                }
                $seen[$trace] = $curve['removed'];
            }
            if (! $valid || count(array_filter($seen)) >= max(1, count($curves))) {
                $fail('Not a view of these curves.');
            }
        };
    }

    /** A plain list of whole numbers. One rule for the whole list: a rule per number would be very slow. */
    private static function samples(int $max, int $limit = 128): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max, $limit) {
            if (! is_array($value) || ! array_is_list($value) || count($value) > $max) {
                $fail('Not a list of samples.');

                return;
            }
            foreach ($value as $number) {
                if (! is_int($number) || $number < -128 || $number > $limit) {
                    $fail('Not a list of samples.');

                    return;
                }
            }
        };
    }
}
