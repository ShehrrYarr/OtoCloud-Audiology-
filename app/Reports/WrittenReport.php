<?php

namespace App\Reports;

use App\Audiology\HearingLossGrade;
use App\Audiology\HearingLossType;
use App\DeviceTests\AbrReading;
use App\Diagnostics\Calculations;
use App\Diagnostics\Catalog;
use App\Enums\Conduction;
use App\Enums\Ear;
use App\Enums\HearingScale;
use App\Enums\Gender;
use App\Models\AudiogramPoint;
use App\Models\DeviceTest;
use App\Models\TympanometryRecord;

/**
 * Page 1 of the clinical report: history, tests done, the written result of
 * each test, and the management plan. Used by the suite's Report tab and by
 * the printed report, so both always say the same.
 *
 * Result sentences are written from the saved values. An edited sentence is
 * stored with the automatic one it replaced, so later changes to the results
 * can be pointed out ("stale"). The type of a hearing loss follows the
 * clinic's rules (HearingLossType); what fits no rule is marked for review.
 *
 * session.report_json: ['text' => [key => ['text' => …, 'auto' => …]]]
 */
final class WrittenReport
{
    public const MAX_LENGTH = 3000;

    /** Modules without a page of their own: page 1 already says everything. */
    public const TEXT_ONLY = ['otoscopy', 'tuning_fork', 'wr_comments'];

    /** Modules without a results section of their own under the usual tests. */
    private const PRINTED_FIRST = ['otoscopy', 'tuning_fork', 'video_otoscopy'];

    /** Lines printed centred and in italics under the results they explain. */
    private const NOTES = ['bera_result', 'oae_meaning'];

    private array $saved;

    /** Answers of the history checks (HistoryChecks::answers). */
    private array $checks;

    public function __construct(private ReportContext $ctx)
    {
        $this->saved = (array) data_get($ctx->session?->report_json, 'text', []);
        $this->checks = (array) data_get($ctx->session?->report_json, 'history_checks', []);
    }

    /** @return array<string, array{answer: string, ear: ?string, time: string, text: string}> */
    public function historyAnswers(): array
    {
        return $this->checks;
    }

    /**
     * Sections in print order. A line's key is what the Report tab saves it under.
     *
     * @return list<array{key: string, title: string, lines: list<array{key: string, label: string, auto: string, text: string, edited: bool, stale: bool, values: ?string, review: ?string, note: bool}>, fork?: array, readonly?: bool, bullets?: bool}>
     */
    public function sections(): array
    {
        $sections = [
            $this->section('history', '', ['' => ['', '']]),
            $this->section('tests_done', '', ['' => ['', $this->testsDone()]]),
            $this->section('otoscopy', 'Otoscopic Examinations', array_map(fn ($ear) => [ucfirst($ear), Catalog::otoscopyText($this->ctx->module('otoscopy'), $ear)], ['right' => 'right', 'left' => 'left'])),
        ];

        if (array_intersect($reflex = $this->auropalpebral(), ['Present', 'Absent'])) {
            $sections[] = $this->section('apr', 'Auropalpebral Reflexes', ['right' => ['Right', $reflex['right']], 'left' => ['Left', $reflex['left']]]);
        }
        if ($this->isDone('tuning_fork')) {
            $sections[] = ['key' => 'tuning_fork', 'title' => 'Tuning Fork Tests', 'lines' => [], 'fork' => $this->tuningFork()];
        }
        if ($this->ctx->tymps->isNotEmpty()) {
            $sections[] = $this->section('imp', 'Tympanometry', ['right' => ['Right', $this->tymp('right')], 'left' => ['Left', $this->tymp('left')]]);
        }
        if ($this->ctx->reflexes->isNotEmpty()) {
            $sections[] = $this->section('reflexes', 'Acoustic Reflexes', ['right' => ['Right', $this->reflexes('right')], 'left' => ['Left', $this->reflexes('left')]]);
        }
        if ($this->ctx->points->isNotEmpty()) {
            $sections[] = $this->section('aud', 'Pure Tone Audiometry', $this->audiogram());
        }

        if ($abr = $this->ctx->device->abr()) {
            $sections[] = $this->section('bera', 'Brain Evoked Response Audiometry (BERA)', $this->bera($abr));
        }
        if ($oae = $this->ctx->device->printedByEar('oae')) {
            $sections[] = $this->section('oae', 'Otoacoustic Emissions (OAEs)', $this->otoacoustic($oae));
        }

        foreach (Catalog::keys() as $key) {
            if (! in_array($key, self::PRINTED_FIRST, true) && $this->isDone($key)) {
                $sections[] = $this->section($key, Catalog::get($key)['label'], $this->module($key));
            }
        }

        if (($diagnosis = trim((string) $this->ctx->session?->diagnosis)) !== '') {
            $sections[] = ['key' => 'diagnosis', 'title' => 'Diagnosis / Impression', 'readonly' => true,
                'lines' => [['key' => 'diagnosis', 'label' => '', 'auto' => $diagnosis, 'text' => $diagnosis, 'edited' => false, 'stale' => false, 'values' => null, 'review' => null, 'note' => false]]];
        }

        $sections[] = [...$this->section('plan', 'Management Plan', ['' => ['', $this->plan()]]), 'bullets' => true];

        return $sections;
    }

    /** Editable lines by key. */
    public function lines(): array
    {
        return collect($this->sections())->reject(fn ($s) => $s['readonly'] ?? false)
            ->flatMap(fn ($s) => $s['lines'])->keyBy('key')->all();
    }

    /**
     * report_json after saving one line. Null or an unchanged text goes back to the automatic
     * one, and so does an empty text, except in the plan: what was deleted there stays deleted.
     *
     * @param  ?array  $checks  the answered history checks, when the history is saved
     */
    public function withText(string $key, ?string $text, ?array $checks = null): ?array
    {
        $line = $this->lines()[$key] ?? throw new \InvalidArgumentException("Unknown report line [{$key}].");
        $saved = $this->saved;
        $reset = $text === null || (trim($text) === '' && $key !== 'plan');
        $text = trim((string) $text);

        if ($reset || $text === $line['auto']) {
            unset($saved[$key]);
        } else {
            $saved[$key] = ['text' => $text, 'auto' => $line['auto']];
        }

        $checks = $key === 'history' ? HistoryChecks::answers($checks ?? $this->checks, $text) : $this->checks;

        return array_filter(['text' => $saved, 'history_checks' => $checks]) ?: null;
    }

    /** "Refer back to Dr. …", or null for a client without a referring doctor. */
    public function referral(): ?string
    {
        $doctor = $this->ctx->patient?->referringDoctor;

        return $doctor ? "Refer back to {$doctor->name}" : null;
    }

    /** Does this plan already send the client back to their doctor? */
    public function mentionsReferral(string $plan): bool
    {
        return $this->referral() !== null
            && preg_match('/'.preg_quote($this->referral(), '/').'(?!\pL)/iu', $plan) === 1;
    }

    /** The referral first, then the recommendations. */
    private function plan(): string
    {
        $recommendations = trim((string) $this->ctx->session?->recommendations);

        return $this->mentionsReferral($recommendations) ? $recommendations : trim("{$this->referral()}\n{$recommendations}");
    }

    /** Has the test been done in this session (and not just opened)? */
    public function isDone(string $module): bool
    {
        return Catalog::hasResults($module, $this->ctx->module($module));
    }

    /** @param  array<string, array{0: string, 1: string, 2?: ?string, 3?: ?string}>  $lines  name => [label, text, values behind it, why it needs review] */
    private function section(string $key, string $title, array $lines): array
    {
        return ['key' => $key, 'title' => $title, 'lines' => collect($lines)->map(function (array $line, string $name) use ($key) {
            [$label, $auto] = $line;
            $lineKey = $name === '' ? $key : "{$key}_{$name}";
            $saved = $this->saved[$lineKey] ?? null;

            return [
                'key' => $lineKey, 'label' => $label, 'auto' => $auto,
                'text' => (string) ($saved['text'] ?? $auto),
                'edited' => $saved !== null,
                'stale' => $saved !== null && $auto !== '' && ($saved['auto'] ?? '') !== $auto && ! $this->sameItems($saved['text'], $auto),
                'values' => $line[2] ?? null,
                'review' => $saved === null ? ($line[3] ?? null) : null, // edited: already looked at
                'note' => in_array($lineKey, self::NOTES, true),
            ];
        })->values()->all()];
    }

    /** The same lines, in any order. */
    private function sameItems(string $a, string $b): bool
    {
        $items = fn (string $text) => collect(preg_split('/\R/', $text))->map(fn ($row) => trim($row))->filter()->sort()->values()->all();

        return $items($a) === $items($b);
    }

    private function testsDone(): string
    {
        $tests = [];
        if ($this->isDone('otoscopy') || $this->isDone('video_otoscopy') || isset($this->saved['otoscopy_right']) || isset($this->saved['otoscopy_left'])) {
            $tests[] = 'Clinical Examinations';
        }
        $hearing = $this->ctx->points->isNotEmpty();
        if ($hearing) {
            $tests[] = 'Pure Tone Audiometry';
        }
        $middleEar = $this->ctx->tymps->isNotEmpty() || $this->ctx->reflexes->isNotEmpty();
        if ($this->ctx->tymps->isNotEmpty()) {
            $tests[] = 'Tympanometry';
        }
        if ($this->ctx->reflexes->isNotEmpty()) {
            $tests[] = 'Acoustic Reflexes';
        }
        if ($this->isDone('tuning_fork')) {
            $hearing = true;
            $tests[] = 'Tuning Fork tests';
        }
        foreach (['abr' => 'Brain Evoked Response Audiometry', 'oae' => 'Otoacoustic Emissions (OAEs)'] as $kind => $label) {
            if ($this->ctx->device->printedByEar($kind)) {
                $hearing = true;
                $tests[] = $label;
            }
        }
        foreach (Catalog::keys() as $key) {
            // The speech table, graph and comments are one test to the reader.
            if (! in_array($key, self::PRINTED_FIRST, true) && $this->isDone($key)) {
                $hearing = true;
                $tests[] = in_array($key, ['speech_table', 'speech_graph', 'wr_comments'], true) ? 'Speech Audiometry' : Catalog::get($key)['label'];
            }
        }

        $tests = array_values(array_unique($tests));
        if ($tests === []) {
            return '';
        }

        $purpose = collect([$hearing ? 'hearing' : null, $middleEar ? 'middle ear' : null])->filter()->implode(' and ');

        return collect($tests)->join(', ', ' and ').' done'.($purpose !== '' ? " for {$purpose} evaluation" : '').'.';
    }

    /** @return array{frequency: ?string, weber: ?string, ears: array<string, array<string, string>>} */
    private function tuningFork(): array
    {
        $data = $this->ctx->module('tuning_fork');
        [$fields, $grid] = Catalog::get('tuning_fork')['sections'];
        $weber = collect($fields['fields'])->firstWhere('key', 'weber')['options'];

        $ears = [];
        foreach ($grid['columns'] as $column) {
            foreach (Catalog::EARS as $ear => $label) {
                if ($value = $data['results'][$ear][$column['key']] ?? null) {
                    $ears[$column['label']][$label] = $column['options'][$value] ?? $value;
                }
            }
        }

        return [
            'frequency' => isset($data['frequency']) ? $data['frequency'].' Hz' : null,
            'weber' => isset($data['weber']) ? ($weber[$data['weber']] ?? $data['weber']) : null,
            'ears' => $ears,
        ];
    }

    private function tymp(string $ear): string
    {
        /** @var ?TympanometryRecord $record */
        $record = $this->ctx->tymp($ear) ?? $this->ctx->tymps->firstWhere('ear', $ear);
        if (! $record) {
            return 'Not tested.';
        }

        $text = $record->typeText($this->ctx->session?->patientAge());

        return $text !== null ? "{$text}." : "Tympanogram recorded at {$record->probe_hz} Hz, see the tympanogram page.";
    }

    private function reflexes(string $ear): string
    {
        $parts = [];
        foreach (['ipsi' => 'Ipsilateral', 'contra' => 'Contralateral'] as $mode => $label) {
            $found = $this->ctx->reflexes->where('ear', $ear)->where('mode', $mode)->sortBy('frequency_hz');
            if ($found->isEmpty()) {
                continue;
            }
            [$absent, $present] = $found->partition(fn ($r) => $r->absent);
            $parts[] = "{$label} reflexes ".collect([
                $present->isNotEmpty() ? 'present at '.$this->frequencies($present->pluck('frequency_hz')->all()) : null,
                $absent->isNotEmpty() ? 'absent at '.$this->frequencies($absent->pluck('frequency_hz')->all()) : null,
            ])->filter()->implode(' and ');
        }

        return $parts === [] ? 'Not tested.' : implode('. ', $parts).'.';
    }

    /** @return array<string, array{0: string, 1: string, 2?: ?string, 3?: ?string}> */
    private function audiogram(): array
    {
        $freeField = $this->ctx->points->contains(fn (AudiogramPoint $p) => $p->conduction === Conduction::FreeField);
        $lines = [];

        foreach (['right' => Ear::Right, 'left' => Ear::Left] as $key => $ear) {
            $points = $this->ctx->points->filter(fn (AudiogramPoint $p) => $p->ear === $ear);
            if ($points->isNotEmpty() || ! $freeField) {
                $lines[$key] = [ucfirst($key), ...($points->isEmpty() ? ['Not tested.'] : $this->thresholds($ear))];
            }
        }
        if ($freeField) {
            $lines['ff'] = ['Free field', 'Free field thresholds are shown on the audiogram.'];
        }

        return $lines;
    }

    /** @return array{0: string, 1?: ?string, 2?: ?string} [text, values behind it, why it needs review] */
    private function thresholds(Ear $ear): array
    {
        $scale = HearingScale::forLab($this->ctx->lab);
        $air = HearingLossGrade::thresholds($this->ctx->points, $ear, Conduction::Air)->filter(fn (AudiogramPoint $p) => $p->frequency_hz <= 8000);

        if ($air->isEmpty()) {
            return ['Results are shown on the audiogram.'];
        }

        $raised = $air->reject(fn (AudiogramPoint $p) => $scale->isNormal(HearingLossGrade::level($p)))->keys()->all();
        $loss = HearingLossType::forEar($this->ctx->points, $ear, $scale);

        if ($loss['ac'] === null) {
            return [$raised === []
                ? 'Thresholds are within normal limits at the frequencies tested.'
                : 'Raised thresholds at '.$this->frequencies($raised).'. Not enough thresholds for a pure tone average.'];
        }

        $grade = HearingLossGrade::forEar($this->ctx->points, $ear, $scale);
        $regions = $grade['regions'];

        $text = match (true) {
            $raised === [] => 'Hearing threshold levels are within normal range.',
            $loss['normal'] && $scale->usesRange() => 'Hearing threshold levels are within normal range from 250 Hz to 4 kHz, with raised thresholds at '.$this->frequencies($raised).'.',
            $loss['normal'] => 'Pure tone average is within normal limits, with raised thresholds at '.$this->frequencies($raised).'.',
            // "Moderately severe high frequency sensorineural hearing loss.", "Mild to moderate hearing loss at mid and high frequencies."
            default => $grade['grade'].(count($regions) === 1 ? " {$regions[0]} frequency" : '').($loss['type'] ? " {$loss['type']}" : '').' hearing loss'
                .(count($regions) > 1 ? ' at '.implode(' and ', $regions).' frequencies' : '').'.'.($loss['bone_tested'] ? '' : ' Bone conduction not tested.'),
        };

        $values = "AC {$loss['ac']} dB HL (average of {$scale->rangeLabel(true)}".($scale->usesRange() ? '' : ", {$scale->label()}").')';
        if ($loss['bc'] !== null) {
            $values .= " · BC {$loss['bc']} dB HL · gap {$loss['gap']} dB";
            if ($loss['frequencies'] !== $scale->frequencies()) {
                $values .= ' (BC and gap at '.$this->frequencies($loss['frequencies']).')';
            }
        }

        return [$text, $values, $loss['review']];
    }

    /** @return array{right: string, left: string} */
    private function auropalpebral(): array
    {
        $data = $this->ctx->module('otoscopy');

        return array_map(fn ($key) => Catalog::APR[$data[$key] ?? ''] ?? '', ['right' => 'right_apr', 'left' => 'left_apr']);
    }

    /**
     * How the ABR was done, the quick test's result, and down to which level wave V was seen.
     *
     * @param  array<string, AbrReading>  $readings  by ear
     */
    private function bera(array $readings): array
    {
        $how = array_map(function (AbrReading $r) {
            $kind = trim(($r->polarity() === 'Alternating' ? 'Alternating bipolar' : $r->polarity()).' '.(AbrReading::STIMULI[$r->stimulus()] ?? '').' stimulus');

            return ucfirst($kind).' was presented at the rate of '.round($r->rate(), 1).' sweeps per second, with '.round($r->windowMs(), 1).'ms time window in';
        }, $readings);
        $method = count($how) === 2 && $how['right'] === $how['left']
            ? "{$how['right']} both ears separately."
            : collect($how)->map(fn ($text, $ear) => "{$text} ".ucfirst($ear).' ear.')->implode(' ');
        $unknown = collect($readings)->contains(fn (AbrReading $r) => $r->stimulus() === null);

        $lines = ['method' => ['', $method, null, $unknown ? 'Choose Click or Chirp on the ABR tab.' : null]];

        [$quick, $full] = collect($readings)->partition(fn (AbrReading $r) => $r->isQuick());
        foreach ($quick as $ear => $r) {
            $level = collect($r->shown())->min('level');
            $lines[$ear] = [ucfirst($ear), ($result = $r->result()) ? mb_strtoupper(DeviceTest::RESULTS[$result]).($level !== null ? " at {$level}dBnHL" : '').' (QuickABR)' : '', null,
                $result ? null : 'Choose the QuickABR result on the ABR tab.'];
        }
        if ($full->isNotEmpty()) {
            $lines['result'] = ['', ...$this->waveV($full->all())];
        }

        return $lines;
    }

    /**
     * "Wave V was evoked till intensity of 90dBnHL in Right ear and response was seen till intensity of 85dBnHL (doubtful at 80dBnHL) in Left ear."
     *
     * @param  array<string, AbrReading>  $readings
     * @return array{0: string, 1: null, 2: ?string}
     */
    private function waveV(array $readings): array
    {
        $found = [];
        $open = [];
        foreach ($readings as $ear => $reading) {
            ['seen' => $seen, 'doubtful' => $doubtful, 'none' => $none] = $reading->threshold();
            $highest = collect($reading->shown())->max('level');
            // The second ear's words follow "and".
            $found[$ear] = match (true) {
                $seen !== null => ["Wave V was evoked till intensity of {$seen}dBnHL", "response was seen till intensity of {$seen}dBnHL", $doubtful !== null ? " (doubtful at {$doubtful}dBnHL)" : ''],
                $doubtful !== null => ["Wave V was doubtful at {$doubtful}dBnHL", "response was doubtful at {$doubtful}dBnHL", ''],
                $none => ["No response was seen up to {$highest}dBnHL", "no response was seen up to {$highest}dBnHL", ''],
                default => null,
            };
            if ($found[$ear] === null) {
                $open[] = ucfirst($ear);
            }
        }
        $found = array_filter($found);

        if (count($found) === 2 && $found['right'] === $found['left']) {
            $text = $found['right'][0].$found['right'][2].' in both ears.';
        } else {
            $parts = [];
            foreach ($found as $ear => $words) {
                $parts[] = $words[$parts === [] ? 0 : 1].$words[2].' in '.ucfirst($ear).' ear';
            }
            $text = $parts === [] ? '' : implode(' and ', $parts).'.';
        }

        return [$text, null, $open === [] ? null : 'Wave V isn\'t marked yet for the '.implode(' and ', $open).' ear. Mark it on the ABR tab, or choose "No response" there.'];
    }

    /** @param  array<string, DeviceTest>  $tests  by ear */
    private function otoacoustic(array $tests): array
    {
        $lines = [];
        foreach ($tests as $ear => $test) {
            $result = $test->result();
            $lines[$ear] = [ucfirst($ear), $result ? mb_strtoupper(DeviceTest::RESULTS[$result]) : '', null, $result ? null : 'The Sentiero did not report a Pass. Choose the result on the OAE tab.'];
        }

        $passed = array_keys(array_filter($tests, fn (DeviceTest $t) => $t->result() === 'pass'));
        if ($passed !== []) {
            $whose = match ($this->ctx->patient?->gender) {
                Gender::Male => 'his',
                Gender::Female => 'her',
                default => 'the',
            };
            $where = count($passed) === 2 ? '' : ' in '.ucfirst($passed[0]).' ear';
            $lines['meaning'] = ['', "“PASS” hearing screening{$where} indicates that {$whose} hearing threshold levels are better than 35dBnHL."];
        }

        return $lines;
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function module(string $key): array
    {
        $data = $this->ctx->module($key);
        $lines = match ($key) {
            'speech_table' => $this->speechTable($data),
            'speech_graph' => $this->speechGraph($data),
            'wr_comments' => [
                'right' => ['Right', trim((string) ($data['right'] ?? ''))],
                'left' => ['Left', trim((string) ($data['left'] ?? ''))],
                'general' => ['', trim(($data['general'] ?? '').(isset($data['reliability']) ? "\nReliability: {$data['reliability']}." : ''))],
            ],
            'mld' => ['both' => ['', ($mld = Calculations::compute('mld', $data, $data)) !== null ? "Masking level difference {$mld} dB." : '']],
            'sisi' => $this->sisi($data),
            'quicksin' => ['both' => ['', collect(Calculations::summary($key, $data))->map(fn ($s) => "{$s[0]}: {$s[1]}.")->implode(' ')]],
            'dpoae', 'teoae' => $this->emissions($data),
            'abris' => $this->screening($data),
            default => [],
        };

        $lines = array_filter($lines, fn ($line) => $line[1] !== '');

        return $lines ?: ['both' => ['', 'See the attached '.Catalog::get($key)['label'].' page.']];
    }

    private function speechTable(array $data): array
    {
        return collect(['right' => 'Right', 'left' => 'Left', 'binaural' => 'Binaural'])->map(function ($label, $ear) use ($data) {
            $row = $data['results'][$ear] ?? [];
            $parts = array_filter([
                isset($row['srt']) ? "SRT {$row['srt']} dB HL" : null,
                isset($row['sdt']) ? "SDT {$row['sdt']} dB HL" : null,
                isset($row['wrs']) ? "word recognition {$row['wrs']}%".(isset($row['wrs_level']) ? " at {$row['wrs_level']} dB HL" : '') : null,
            ]);

            return [$label, $parts ? ucfirst(implode(', ', $parts)).'.' : ''];
        })->all();
    }

    private function speechGraph(array $data): array
    {
        $labels = collect(Catalog::get('speech_graph')['sections'])->flatMap(fn ($s) => $s['columns'] ?? [])->firstWhere('key', 'condition')['options'] ?? [];

        return collect($data['points'] ?? [])->filter(fn ($p) => isset($p['condition'], $p['score'], $p['level']))
            ->groupBy('condition')
            ->map(function ($points, $condition) use ($labels) {
                $best = $points->sortBy([['score', 'desc'], ['level', 'asc']])->first();

                return [$labels[$condition] ?? $condition, "Best score {$best['score']}% at {$best['level']} dB HL."];
            })->all();
    }

    private function sisi(array $data): array
    {
        return collect(Catalog::EARS)->map(function ($label, $ear) use ($data) {
            $scores = [];
            foreach ($data['results'][$ear] ?? [] as $frequency => $row) {
                if (($score = Calculations::compute('sisi_score', $row, $data)) !== null) {
                    $scores[] = $this->frequencies([(int) $frequency])." {$score}% (".mb_strtolower(Calculations::sisiResult($score)).')';
                }
            }

            return [$label, $scores ? 'SISI score '.implode(', ', $scores).'.' : ''];
        })->all();
    }

    private function emissions(array $data): array
    {
        return collect(Catalog::EARS)->map(function ($label, $ear) use ($data) {
            $passed = collect($data['bands'][$ear] ?? [])->map(fn ($row) => Calculations::compute('band_pass', $row, $data))->filter(fn ($v) => $v !== null);
            $bands = $passed->isNotEmpty() ? $passed->filter(fn ($v) => $v === 'Yes')->count()." of {$passed->count()} bands passed" : null;
            $result = $this->result($data['summary'][$ear]['result'] ?? null);
            $notes = rtrim(trim((string) ($data['summary'][$ear]['notes'] ?? '')), '.');

            return [$label, collect([collect([$result, $bands])->filter()->implode(', '), $notes])->filter()->map(fn ($t) => ucfirst($t).'.')->implode(' ')];
        })->all();
    }

    private function screening(array $data): array
    {
        return collect(Catalog::EARS)->map(function ($label, $ear) use ($data) {
            $row = $data['results'][$ear] ?? [];
            $result = $this->result($row['result'] ?? null);

            return [$label, $result ? $result.(isset($row['level']) && $row['result'] !== 'not_tested' ? " at {$row['level']} dB nHL" : '').'.' : ''];
        })->all();
    }

    private function result(?string $value): ?string
    {
        return $value ? ['pass' => 'Pass', 'refer' => 'Refer', 'incomplete' => 'Incomplete', 'not_tested' => 'Not tested'][$value] ?? $value : null;
    }

    /** "500 Hz, 1 kHz and 4 kHz" */
    private function frequencies(array $hz): string
    {
        return collect($hz)->map(fn (int $f) => $f >= 1000 ? ($f / 1000).' kHz' : "{$f} Hz")->join(', ', ' and ');
    }
}
