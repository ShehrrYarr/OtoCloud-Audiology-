<?php

use App\Audiology\HearingLossGrade;
use App\Charts\AudiogramChart;
use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\HearingScale;
use App\Enums\Stimulus;
use App\Enums\Transducer;
use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/*
 * AUD: manual pure-tone audiometry. Points come from the virtual audiometer
 * (keyboard / Stimuli button), from clicking the charts, or from the table.
 * Chart + overlay options live on the session (counseling_overlays_json).
 *
 * A masked threshold supersedes the unmasked one at the same ear, conduction,
 * curve and frequency: storing it removes the unmasked point (with Undo), and
 * an unmasked entry is refused while a masked one is there.
 *
 * "Delete AC" / "Delete BC" remove one ear's (or both ears') whole air or bone
 * curve of the selected curve type, masked and unmasked.
 *
 * Undo / redo: every change to points (store, remove, table, Delete AC/BC,
 * Copy BC, Clear) and to the chart display (overlays, chart options) is one
 * step in a 10-step history that lives while the page is open. A step keeps
 * the before/after state of each spot it touched; undo only puts back spots
 * that still look as the step left them, so later edits are never lost.
 */
new class extends Component {
    /** Quick-entry table rows: key => [label, ear, conduction, masked]. */
    public const ROWS = [
        'right_air' => ['Right air', 'right', 'air', false],
        'right_air_m' => ['Right air (masked)', 'right', 'air', true],
        'right_bone' => ['Right bone', 'right', 'bone', false],
        'right_bone_m' => ['Right bone (masked)', 'right', 'bone', true],
        'ff1' => ['Free field 1', 'ff1', 'free_field', false],
        'left_air' => ['Left air', 'left', 'air', false],
        'left_air_m' => ['Left air (masked)', 'left', 'air', true],
        'left_bone' => ['Left bone', 'left', 'bone', false],
        'left_bone_m' => ['Left bone (masked)', 'left', 'bone', true],
        'ff2' => ['Free field 2', 'ff2', 'free_field', false],
    ];

    public const OVERLAYS = [
        'banana' => ['Speech banana', 'ri-leaf-line'],
        'severity' => ['Severity areas', 'ri-stack-line'],
        'sounds' => ['Sound examples', 'ri-volume-up-line'],
        'phonemes' => ['Phonemes', 'ri-font-size'],
    ];

    #[Locked]
    public int $sessionId;

    public string $curve = 'HL';

    public bool $hf = false;

    public bool $hideUnmasked = false;

    public bool $offsetBone = false;

    /** @var list<string> */
    public array $overlays = [];

    public bool $showTable = false;

    /** Hearing-loss scale for the PTA grade and severity bands; remembered per user. */
    public string $scale = 'bsa';

    /**
     * Undo history, oldest first (at most HISTORY steps), and the redo list.
     * A step: ['id', 'label', 'points' => [spot key => [before, after]], 'display' => [property => [before, after]]],
     * where a point state is null (no point) or its stored values. See record() / applyStep().
     */
    #[Locked]
    public array $undoStack = [];

    #[Locked]
    public array $redoStack = [];

    private const HISTORY = 10;

    /** Chart options that are undo steps, with their names for notes. */
    private const DISPLAY_OPTIONS = ['hf' => 'HF audiogram', 'hideUnmasked' => 'Hide unmasked where masked exist', 'offsetBone' => 'Offset bone symbols'];

    /** Display state captured in updating() for the chart option being switched. */
    private ?array $displayBefore = null;

    public function mount(AudiologySession $session): void
    {
        $this->authorize('update', $session->patient);
        $this->sessionId = $session->id;

        $options = $session->counseling_overlays_json ?? [];
        $this->overlays = array_values(array_intersect($options['overlays'] ?? [], array_keys(self::OVERLAYS)));
        $this->hf = (bool) ($options['hf'] ?? $session->audiogramPoints()->where('frequency_hz', '>', 8000)->exists());
        $this->hideUnmasked = (bool) ($options['hide_unmasked'] ?? false);
        $this->offsetBone = (bool) ($options['offset_bone'] ?? false);
        $this->scale = HearingScale::forUser(auth()->user())->value;
    }

    public function hearingScale(): HearingScale
    {
        return HearingScale::tryFrom($this->scale) ?? HearingScale::DEFAULT;
    }

    #[Computed]
    public function session(): AudiologySession
    {
        return AudiologySession::findOrFail($this->sessionId);
    }

    /** @return Collection<int, AudiogramPoint> */
    #[Computed]
    public function points(): Collection
    {
        return $this->session->audiogramPoints()->orderBy('frequency_hz')->get();
    }

    public function chart(string $side): string
    {
        return (new AudiogramChart($side, $this->points, [
            'hf' => $this->hf,
            'overlays' => $this->overlays,
            'hide_unmasked' => $this->hideUnmasked,
            'offset_bone' => $this->offsetBone,
            'scale' => $this->hearingScale(),
            'id' => "aud-{$this->sessionId}-{$side}",
        ]))->render();
    }

    public function pta(Ear $ear): array
    {
        return HearingLossGrade::forEar($this->points, $ear, $this->hearingScale());
    }

    /** Table cell text for one row/frequency in the current curve. */
    public function cell(string $row, int $frequency): string
    {
        [, $ear, $conduction, $masked] = self::ROWS[$row];
        $point = $this->points->first(fn (AudiogramPoint $p) => $p->ear->value === $ear && $p->conduction->value === $conduction
            && $p->masked === $masked && $p->curve_type->value === $this->curve && $p->frequency_hz === $frequency);

        return $point ? $point->db_hl.($point->no_response ? ' NR' : '') : '';
    }

    /** Returns false when an unmasked entry is refused because a masked threshold is already there. */
    public function storePoint(array $point): bool
    {
        $data = validator($point, [
            'ear' => ['required', Rule::enum(Ear::class)],
            'conduction' => ['required', Rule::enum(Conduction::class)],
            'transducer' => ['required', Rule::enum(Transducer::class)],
            'stimulus' => ['required', Rule::enum(Stimulus::class)],
            'masked' => ['required', 'boolean'],
            'masking_level_db' => ['nullable', 'integer', 'between:0,120'],
            'curve_type' => ['required', Rule::enum(CurveType::class)],
            'frequency_hz' => ['required', 'integer', Rule::in(AudiogramChart::frequencies(true))],
            'db_hl' => ['required', 'integer', 'between:'.AudiogramPoint::MIN_DB.','.AudiogramPoint::MAX_DB],
            'no_response' => ['required', 'boolean'],
        ])->validate();

        $this->guardCombination($data);

        $spot = [
            'audiology_session_id' => $this->sessionId,
            'ear' => $data['ear'],
            'conduction' => $data['conduction'],
            'curve_type' => $data['curve_type'],
            'frequency_hz' => $data['frequency_hz'],
        ];

        if (! $data['masked'] && ($masked = AudiogramPoint::where($spot)->where('masked', true)->first())) {
            $this->dispatch('toast', type: 'warning', timeout: 8000, message: self::describe($masked).' already has a masked threshold ('
                .self::level($masked).'). Delete it first to enter an unmasked value.');

            return false;
        }

        $begun = $this->begin(self::spotKeys($data['ear'], $data['conduction'], $data['curve_type'], $data['frequency_hz']));

        $replaced = DB::transaction(function () use ($spot, $data) {
            AudiogramPoint::updateOrCreate(
                [...$spot, 'masked' => $data['masked']],
                [
                    'transducer' => $data['transducer'],
                    'stimulus' => $data['stimulus'],
                    'masking_level_db' => $data['masked'] ? $data['masking_level_db'] : null,
                    'db_hl' => $data['db_hl'],
                    'no_response' => $data['no_response'],
                ],
            );

            $unmasked = $data['masked'] ? AudiogramPoint::where($spot)->where('masked', false)->first() : null;
            $unmasked?->delete();

            return $unmasked;
        });

        if ($data['frequency_hz'] > 8000 && ! $this->hf) {
            $this->hf = true;
            $this->saveOptions();
        }

        unset($this->points);
        $id = $this->record(($data['masked'] ? 'store masked ' : 'store ')
            .self::spotLabel($data['ear'], $data['conduction'], $data['curve_type'], $data['frequency_hz'])
            .' '.$data['db_hl'].' dB'.($data['no_response'] ? ' NR' : ''), $begun);

        if ($replaced) {
            $this->dispatch('toast', type: 'dark', timeout: 10000,
                message: 'Replaced unmasked '.self::level($replaced).' ('.self::describe($replaced).').',
                action: $id ? self::undoAction($id) : null);
        }

        return true;
    }

    /** "Right AC, 1 kHz" (+ curve when not HL). */
    private static function describe(AudiogramPoint $point): string
    {
        $ear = match ($point->ear->value) { 'ff1' => 'FF1', 'ff2' => 'FF2', default => ucfirst($point->ear->value) };
        $conduction = match ($point->conduction->value) { 'air' => 'AC', 'bone' => 'BC', default => 'FF' };
        $frequency = $point->frequency_hz >= 1000 ? ($point->frequency_hz / 1000).' kHz' : $point->frequency_hz.' Hz';
        $curve = $point->curve_type->value === 'HL' ? '' : ', '.($point->curve_type->value === 'tinnitus' ? 'tinnitus' : $point->curve_type->value);

        return in_array($point->ear->value, ['ff1', 'ff2'], true) ? "{$ear}, {$frequency}{$curve}" : "{$ear} {$conduction}, {$frequency}{$curve}";
    }

    private static function level(AudiogramPoint $point): string
    {
        return $point->db_hl.' dB'.($point->no_response ? ' NR' : '');
    }

    public function deletePoint(string $ear, string $conduction, string $curve, bool $masked, int $frequency): void
    {
        $begun = $this->begin(self::spotKeys($ear, $conduction, $curve, $frequency));
        $this->session->audiogramPoints()
            ->where(compact('ear', 'conduction'))
            ->where('curve_type', $curve)
            ->where('masked', $masked)
            ->where('frequency_hz', $frequency)
            ->delete();

        unset($this->points);
        $this->record('clear '.($masked ? 'masked ' : '').self::spotLabel($ear, $conduction, $curve, $frequency), $begun);
    }

    /**
     * Del key: remove the point drawn at the cursor, whatever the masking
     * switch says. Where an old session has both, the masked one (drawn on
     * top) goes first and the next Del removes the unmasked one.
     */
    public function deletePointAt(string $ear, string $conduction, int $frequency): void
    {
        abort_unless(in_array($ear, ['right', 'left', 'ff1', 'ff2'], true), 400);
        abort_unless(in_array($conduction, ['air', 'bone', 'free_field'], true), 400);

        $point = $this->session->audiogramPoints()
            ->where(compact('ear', 'conduction'))
            ->where('curve_type', $this->curve)
            ->where('frequency_hz', $frequency)
            ->orderByDesc('masked')
            ->first();

        if (! $point) {
            $this->dispatch('toast', type: 'secondary', message: 'No point at '.self::spotLabel($ear, $conduction, $this->curve, $frequency).'.');

            return;
        }

        $begun = $this->begin(self::spotKeys($ear, $conduction, $this->curve, $frequency));
        $point->delete();
        unset($this->points);
        $this->record('remove '.($point->masked ? 'masked ' : '').self::spotLabel($ear, $conduction, $this->curve, $frequency).' ('.self::level($point).')', $begun);
    }

    /** "Right AC 2 kHz", "Left BC (MCL) 750 Hz", "FF1 1.5 kHz". */
    private static function spotLabel(string $ear, string $conduction, string $curve, int $frequency): string
    {
        $where = match ($ear) { 'ff1' => 'FF1', 'ff2' => 'FF2', default => ucfirst($ear).' '.($conduction === 'bone' ? 'BC' : 'AC') };
        $type = match ($curve) { 'HL' => '', 'tinnitus' => ' (tinnitus)', default => " ({$curve})" };
        $hz = $frequency < 1000 ? "{$frequency} Hz" : rtrim(rtrim(number_format($frequency / 1000, 1, '.', ''), '0'), '.').' kHz';

        return $where.$type.' '.$hz;
    }

    /** Quick-entry table: "35", "120 NR", "nr 110" or empty (= delete). */
    public function setCell(string $row, int $frequency, string $value): void
    {
        abort_unless(isset(self::ROWS[$row]), 400);
        [, $ear, $conduction, $masked] = self::ROWS[$row];
        $value = trim($value);

        if ($value === '') {
            $this->deletePoint($ear, $conduction, $this->curve, $masked, $frequency);

            return;
        }

        if (! preg_match('/^(nr)?\s*(-?\d{1,3})\s*(nr)?$/i', $value, $m)) {
            $this->addError("cell.{$row}.{$frequency}", 'Use a number like 35 or "120 NR".');

            return;
        }

        $this->resetErrorBag("cell.{$row}.{$frequency}");
        $db = (int) $m[2];
        $existing = $this->points->first(fn (AudiogramPoint $p) => $p->ear->value === $ear && $p->conduction->value === $conduction
            && $p->masked === $masked && $p->curve_type->value === $this->curve && $p->frequency_hz === $frequency);

        $stored = $this->storePoint([
            'ear' => $ear,
            'conduction' => $conduction,
            'transducer' => $existing?->transducer->value ?? match ($conduction) {
                'bone' => 'bone', 'free_field' => 'free_field', default => $frequency > 8000 ? 'hf_phone' : 'phone',
            },
            'stimulus' => $existing?->stimulus->value ?? ($conduction === 'free_field' ? 'warble' : 'tone'),
            'masked' => $masked,
            'masking_level_db' => $existing?->masking_level_db,
            'curve_type' => $this->curve,
            'frequency_hz' => $frequency,
            'db_hl' => max(AudiogramPoint::MIN_DB, min(AudiogramPoint::MAX_DB, $db)),
            'no_response' => ! empty($m[1]) || ! empty($m[3]),
        ]);

        if (! $stored) {
            $this->addError("cell.{$row}.{$frequency}", 'A masked threshold is stored here. Delete it first.');
        }
    }

    /** Points per ear for the Delete AC / BC menus, in the selected curve type. */
    public function curveCount(string $conduction, string $ear): int
    {
        return $this->points->filter(fn (AudiogramPoint $p) => $p->conduction->value === $conduction
            && $p->curve_type->value === $this->curve
            && ($ear === 'both' ? in_array($p->ear->value, ['right', 'left'], true) : $p->ear->value === $ear))->count();
    }

    /** Delete one ear's (or both ears') air or bone curve of the selected curve type, masked and unmasked. */
    public function deleteConduction(string $conduction, string $ears): void
    {
        abort_unless(in_array($conduction, ['air', 'bone'], true) && in_array($ears, ['right', 'left', 'both'], true), 400);
        $label = self::curveLabel($conduction, $ears, $this->curve);

        $points = $this->session->audiogramPoints()
            ->where('conduction', $conduction)
            ->where('curve_type', $this->curve)
            ->whereIn('ear', $ears === 'both' ? ['right', 'left'] : [$ears])
            ->get();

        if ($points->isEmpty()) {
            $this->dispatch('toast', type: 'secondary', message: "No {$label} points to delete.");

            return;
        }

        $begun = $this->begin($points->map(fn (AudiogramPoint $p) => self::keyOf($p))->all());
        DB::transaction(fn () => AudiogramPoint::whereKey($points->modelKeys())->delete());
        unset($this->points);

        $count = $points->count();
        $id = $this->record("delete {$label} ({$count} ".str('point')->plural($count).')', $begun);
        $this->dispatch('toast', type: 'dark', timeout: 10000,
            message: "Deleted {$label} ({$count} ".str('point')->plural($count).').',
            action: $id ? self::undoAction($id) : null);
    }

    /**
     * Copy BC: the unmasked, responding bone points of one ear (selected curve
     * type) that the other ear has no bone point for yet. Unmasked BC is not
     * ear-specific; masked BC and no-response points stay where they are.
     *
     * @return array{0: Collection<int, AudiogramPoint>, 1: int} points to copy, how many were skipped
     */
    private function bonePointsToCopy(string $from, Collection $points): array
    {
        $to = $from === 'right' ? 'left' : 'right';
        $bone = $points->filter(fn (AudiogramPoint $p) => $p->conduction->value === 'bone' && $p->curve_type->value === $this->curve);
        $taken = $bone->filter(fn (AudiogramPoint $p) => $p->ear->value === $to)->pluck('frequency_hz')->all();
        $source = $bone->filter(fn (AudiogramPoint $p) => $p->ear->value === $from && ! $p->masked && ! $p->no_response);
        $copy = $source->reject(fn (AudiogramPoint $p) => in_array($p->frequency_hz, $taken, true))->values();

        return [$copy, $source->count() - $copy->count()];
    }

    /** Points the Copy BC menu would add (shown next to each direction). */
    public function copyBoneCount(string $from): int
    {
        return $this->bonePointsToCopy($from, $this->points)[0]->count();
    }

    public function copyBone(string $from): void
    {
        abort_unless(in_array($from, ['right', 'left'], true), 400);
        $to = $from === 'right' ? 'left' : 'right';
        $source = self::curveLabel('bone', $from, $this->curve);
        $label = "{$source} to ".ucfirst($to);

        [$copy, $skipped] = $this->bonePointsToCopy($from, $this->session->audiogramPoints()->get());
        if ($copy->isEmpty()) {
            $this->dispatch('toast', type: 'secondary', message: $skipped
                ? ucfirst($to)." BC already has points at every {$source} frequency."
                : "No unmasked {$source} points to copy.");

            return;
        }

        $begun = $this->begin($copy->map(fn (AudiogramPoint $p) => self::key($to, 'bone', $this->curve, $p->frequency_hz, false))->all());
        $created = DB::transaction(fn () => $copy->map(fn (AudiogramPoint $p) => $this->session->audiogramPoints()->create([
            'ear' => $to, 'conduction' => 'bone', 'transducer' => $p->transducer?->value ?? 'bone', 'stimulus' => $p->stimulus?->value ?? 'tone',
            'masked' => false, 'masking_level_db' => null, 'curve_type' => $this->curve,
            'frequency_hz' => $p->frequency_hz, 'db_hl' => $p->db_hl, 'no_response' => false,
        ])));

        unset($this->points);

        $count = $created->count();
        $id = $this->record("copy {$label} ({$count} ".str('point')->plural($count).')', $begun);
        $this->dispatch('toast', type: 'dark', timeout: 10000,
            message: "Copied {$label} ({$count} ".str('point')->plural($count).($skipped ? "; {$skipped} skipped, already there" : '').').',
            action: $id ? self::undoAction($id) : null);
    }

    /** "Right AC", "Both ears BC", plus the curve type when it is not HL. */
    private static function curveLabel(string $conduction, string $ears, string $curve): string
    {
        $ear = $ears === 'both' ? 'Both ears' : ucfirst($ears);
        $type = match ($curve) { 'HL' => '', 'tinnitus' => ' (tinnitus)', default => " ({$curve})" };

        return $ear.' '.($conduction === 'air' ? 'AC' : 'BC').$type;
    }

    public function clearCurve(): void
    {
        $points = $this->session->audiogramPoints()->where('curve_type', $this->curve)->get();
        $begun = $this->begin($points->map(fn (AudiogramPoint $p) => self::keyOf($p))->all());
        AudiogramPoint::whereKey($points->modelKeys())->delete();
        unset($this->points);

        $count = $points->count();
        $id = $this->record("clear {$this->curve} ({$count} ".str('point')->plural($count).')', $begun);
        $this->dispatch('toast', message: "{$this->curve} points cleared.", type: 'secondary', action: $id ? self::undoAction($id) : null);
    }

    public function toggleOverlay(string $key): void
    {
        abort_unless(isset(self::OVERLAYS[$key]), 400);
        $begun = $this->begin();
        $on = ! in_array($key, $this->overlays, true);
        $this->overlays = $on ? [...$this->overlays, $key] : array_values(array_diff($this->overlays, [$key]));
        $this->saveOptions();
        $this->record(($on ? 'show ' : 'hide ').self::OVERLAYS[$key][0], $begun);
    }

    public function updating(string $property): void
    {
        if (isset(self::DISPLAY_OPTIONS[$property])) {
            $this->displayBefore = $this->begin();
        }
    }

    public function updated(string $property): void
    {
        if (isset(self::DISPLAY_OPTIONS[$property])) {
            $this->saveOptions();
            if ($this->displayBefore) {
                $this->record(self::DISPLAY_OPTIONS[$property].($this->{$property} ? ' on' : ' off'), $this->displayBefore);
            }
        }

        if ($property === 'curve') {
            abort_unless(CurveType::tryFrom($this->curve), 400);
        }

        if ($property === 'scale') {
            abort_unless(HearingScale::tryFrom($this->scale), 400);
            // Remember the choice for this user; the lab default is untouched.
            auth()->user()->forceFill(['hearing_scale' => $this->scale])->save();
        }
    }

    private function saveOptions(): void
    {
        $this->session->update(['counseling_overlays_json' => [
            ...($this->session->counseling_overlays_json ?? []),
            'overlays' => $this->overlays,
            'hf' => $this->hf,
            'hide_unmasked' => $this->hideUnmasked,
            'offset_bone' => $this->offsetBone,
        ]]);
        unset($this->session);
    }

    // ---- Undo / redo ------------------------------------------------------------

    /** Spot key: one point slot (ear, conduction, curve type, frequency, masked). */
    private static function key(string $ear, string $conduction, string $curve, int $frequency, bool $masked): string
    {
        return "{$ear}|{$conduction}|{$curve}|{$frequency}|".(int) $masked;
    }

    private static function keyOf(AudiogramPoint $p): string
    {
        return self::key($p->ear->value, $p->conduction->value, $p->curve_type->value, $p->frequency_hz, $p->masked);
    }

    /** Both slots (unmasked and masked) at one frequency. */
    private static function spotKeys(string $ear, string $conduction, string $curve, int $frequency): array
    {
        return [self::key($ear, $conduction, $curve, $frequency, false), self::key($ear, $conduction, $curve, $frequency, true)];
    }

    private static function stateOf(?AudiogramPoint $p): ?array
    {
        return $p ? [
            'transducer' => $p->transducer?->value, 'stimulus' => $p->stimulus?->value, 'masking_level_db' => $p->masking_level_db,
            'db_hl' => $p->db_hl, 'no_response' => $p->no_response,
        ] : null;
    }

    /** @return array<string, ?array> spot key => current state */
    private function snapshot(array $keys): array
    {
        $current = $this->session->audiogramPoints()->get()->keyBy(fn (AudiogramPoint $p) => self::keyOf($p));

        return collect($keys)->unique()->mapWithKeys(fn (string $k) => [$k => self::stateOf($current->get($k))])->all();
    }

    private function displayState(): array
    {
        $overlays = $this->overlays;
        sort($overlays);

        return ['overlays' => $overlays, 'hf' => $this->hf, 'hideUnmasked' => $this->hideUnmasked, 'offsetBone' => $this->offsetBone];
    }

    /** State before a change: the given spots plus the chart display. */
    private function begin(array $keys = []): array
    {
        return ['points' => $this->snapshot($keys), 'display' => $this->displayState()];
    }

    /** Store what changed since begin() as one undo step; clears the redo list. Returns the step id (null: nothing changed). */
    private function record(string $label, array $begun): ?string
    {
        $after = $this->snapshot(array_keys($begun['points']));
        $points = [];
        foreach ($begun['points'] as $k => $before) {
            if ($before != $after[$k]) {
                $points[$k] = [$before, $after[$k]];
            }
        }
        $display = [];
        foreach ($this->displayState() as $field => $now) {
            if ($begun['display'][$field] != $now) {
                $display[$field] = [$begun['display'][$field], $now];
            }
        }
        if (! $points && ! $display) {
            return null;
        }

        $id = Str::random(10);
        $this->undoStack = array_slice([...$this->undoStack, compact('id', 'label', 'points', 'display')], -self::HISTORY);
        $this->redoStack = [];

        return $id;
    }

    private static function undoAction(string $id): array
    {
        return ['label' => 'Undo', 'event' => 'aud-undo-step', 'params' => ['id' => $id]];
    }

    public function undo(): void
    {
        $step = array_pop($this->undoStack);
        $step ? $this->replay($step, true) : $this->dispatch('toast', type: 'secondary', message: 'Nothing to undo.');
    }

    public function redo(): void
    {
        $step = array_pop($this->redoStack);
        $step ? $this->replay($step, false) : $this->dispatch('toast', type: 'secondary', message: 'Nothing to redo.');
    }

    /** "Undo" in a note: that step, even if newer steps came after it (spots changed since are kept). */
    #[On('aud-undo-step')]
    public function undoStep(string $id): void
    {
        $index = collect($this->undoStack)->search(fn (array $step) => $step['id'] === $id);
        if ($index === false) {
            return; // already undone, or no longer in the history
        }
        $step = $this->undoStack[$index];
        array_splice($this->undoStack, $index, 1);
        $this->replay($step, true);
    }

    private function replay(array $step, bool $undo): void
    {
        [$done, $total] = $this->applyStep($step, $undo);

        if ($undo) {
            $this->redoStack = array_slice([...$this->redoStack, $step], -self::HISTORY);
        } else {
            $this->undoStack = array_slice([...$this->undoStack, $step], -self::HISTORY);
        }

        // Show the curve type the step changed, so the result is visible.
        $curves = collect(array_keys($step['points']))->map(fn (string $k) => explode('|', $k)[2])->unique();
        if ($curves->count() === 1 && $curves->first() !== $this->curve) {
            $this->curve = $curves->first();
        }

        $verb = $undo ? 'Undone' : 'Redone';
        $kept = $total - $done;
        $this->dispatch('toast', type: $kept ? 'warning' : 'dark', message: match (true) {
            $kept === 0 => "{$verb}: {$step['label']}.",
            $done === 0 => 'Nothing '.($undo ? 'undone' : 'redone')." for {$step['label']}: it was all changed since.",
            default => "{$verb} in part: {$step['label']}. {$kept} of {$total} changed since and ".($kept === 1 ? 'was' : 'were').' kept.',
        });
    }

    /**
     * Put each spot and display option of a step back to its before (undo) or after (redo) state,
     * but only where it still looks as the step left it. Removals go first, and an unmasked point
     * is never put back where a masked one now is (the masking rule).
     *
     * @return array{0: int, 1: int} changes applied, changes in the step
     */
    private function applyStep(array $step, bool $undo): array
    {
        [$from, $to] = $undo ? [1, 0] : [0, 1];
        $current = $this->snapshot(array_keys($step['points']));
        $done = 0;

        DB::transaction(function () use ($step, $from, $to, $current, &$done) {
            $changes = collect($step['points'])->sortBy(fn (array $c) => $c[$to] === null ? 0 : 1);
            foreach ($changes as $k => $change) {
                if ($current[$k] != $change[$from]) {
                    continue;
                }
                [$ear, $conduction, $curve, $frequency, $masked] = explode('|', $k);
                $spot = ['ear' => $ear, 'conduction' => $conduction, 'curve_type' => $curve, 'frequency_hz' => (int) $frequency];
                $points = $this->session->audiogramPoints()->where($spot);

                if ($change[$to] === null) {
                    (clone $points)->where('masked', (bool) $masked)->delete();
                } elseif (! $masked && (clone $points)->where('masked', true)->exists()) {
                    continue;
                } else {
                    $this->session->audiogramPoints()->updateOrCreate([...$spot, 'masked' => (bool) $masked], $change[$to]);
                }
                $done++;
            }
        });

        $display = $this->displayState();
        foreach ($step['display'] as $field => $change) {
            if ($display[$field] == $change[$from]) {
                $this->{$field} = $change[$to];
                $done++;
            }
        }
        if ($step['display']) {
            $this->saveOptions();
        }

        unset($this->points);

        return [$done, count($step['points']) + count($step['display'])];
    }

    /** Reject physically meaningless combinations (e.g. bone conduction on FF1). */
    private function guardCombination(array $data): void
    {
        $valid = match ($data['conduction']) {
            'air' => in_array($data['ear'], ['right', 'left'], true) && in_array($data['transducer'], ['phone', 'insert', 'hf_phone'], true),
            'bone' => in_array($data['ear'], ['right', 'left'], true) && $data['transducer'] === 'bone',
            'free_field' => in_array($data['ear'], ['ff1', 'ff2'], true) && $data['transducer'] === 'free_field',
        };

        if (! $valid) {
            throw \Illuminate\Validation\ValidationException::withMessages(['point' => 'That output cannot record this kind of threshold.']);
        }
    }
}; ?>

@php
    $geometry = AudiogramChart::geometry(false);
    $hfGeometry = AudiogramChart::geometry(true);
    $frequencies = AudiogramChart::frequencies($hf);
@endphp

<div x-data="audiometer({ geometry: @js($geometry), hfGeometry: @js($hfGeometry), curve: $wire.entangle('curve').live, hf: $wire.entangle('hf').live })"
     class="oto-aud">

    {{-- ===== Channel panel (Diagnostic Suite replica) ===== --}}
    <div class="card oto-audiometer mb-3">
        <div class="card-body px-3 py-2">
            <div class="row g-3 align-items-stretch">
                {{-- Channel 1: output + input --}}
                <div class="col-lg-auto d-flex gap-3 oto-channel-col">
                    <div class="oto-channel-list oto-channel-grid">
                        <div class="oto-channel-heading">Output</div>
                        <template x-for="(o, key) in outputs" :key="key">
                            <button type="button" class="oto-channel-option" :class="{ active: ch1.output === key }" :aria-pressed="(ch1.output === key) ? 'true' : 'false'" x-on:click="setOutput(key)" x-text="o.label"></button>
                        </template>
                    </div>
                    <div class="oto-channel-list">
                        <div class="oto-channel-heading">Input</div>
                        <template x-for="(label, key) in inputs" :key="key">
                            <button type="button" class="oto-channel-option" :class="{ active: ch1.input === key }" :aria-pressed="(ch1.input === key) ? 'true' : 'false'" x-on:click="ch1.input = key" x-text="label"></button>
                        </template>
                    </div>
                </div>

                {{-- Display + controls --}}
                <div class="col-lg">
                    <div class="d-flex justify-content-between mb-1 px-1 fs-13">
                        <span class="fw-semibold text-danger">Channel 1</span>
                        <span class="fw-semibold text-primary">Channel 2</span>
                    </div>
                    <div class="oto-display">
                        <div class="oto-display-level">
                            <span class="oto-display-db" x-text="ch1.db"></span><span class="oto-display-unit">dB</span>
                            <div class="oto-display-caption">HL</div>
                        </div>
                        <div class="oto-display-center">
                            <div class="oto-display-caption" x-text="inputs[ch1.input]"></div>
                            <div class="oto-display-freq" x-text="frequencyLabel"></div>
                            <div class="oto-display-caption">Frequency</div>
                        </div>
                        <div class="oto-display-level text-end" :class="{ 'oto-dim': !isMasked }">
                            <span class="oto-display-db" x-text="ch2.db"></span><span class="oto-display-unit">dB</span>
                            <div class="oto-display-caption">HL</div>
                        </div>
                        <div class="oto-display-modes">
                            <span class="d-flex gap-1">
                                <button type="button" :class="{ on: ch1.mode === 'man' }" :aria-pressed="(ch1.mode === 'man') ? 'true' : 'false'" x-on:click="ch1.mode = 'man'">Man</button>
                                <button type="button" :class="{ on: ch1.mode === 'rev' }" :aria-pressed="(ch1.mode === 'rev') ? 'true' : 'false'" x-on:click="ch1.mode = 'rev'">Rev</button>
                                <button type="button" :class="{ on: pulse === 'single' }" :aria-pressed="(pulse === 'single') ? 'true' : 'false'" x-on:click="pulse = 'single'" title="Single pulse">⎍</button>
                                <button type="button" :class="{ on: pulse === 'multi' }" :aria-pressed="(pulse === 'multi') ? 'true' : 'false'" x-on:click="pulse = 'multi'" title="Multi pulse">⎍⎍</button>
                            </span>
                            <span class="d-flex gap-1">
                                <button type="button" :class="{ on: ch2.mode === 'man' }" :aria-pressed="(ch2.mode === 'man') ? 'true' : 'false'" x-on:click="ch2.mode = 'man'">Man</button>
                                <button type="button" :class="{ on: ch2.mode === 'rev' }" :aria-pressed="(ch2.mode === 'rev') ? 'true' : 'false'" x-on:click="ch2.mode = 'rev'">Rev</button>
                                <button type="button" :class="{ on: ch2.mode === 'sim' }" :aria-pressed="(ch2.mode === 'sim') ? 'true' : 'false'" x-on:click="ch2.mode = 'sim'">Sim</button>
                                <button type="button" :class="{ on: ch2.mode === 'alt' }" :aria-pressed="(ch2.mode === 'alt') ? 'true' : 'false'" x-on:click="ch2.mode = 'alt'">Alt</button>
                                <button type="button" :class="{ on: masking }" :aria-pressed="(masking) ? 'true' : 'false'" x-on:click="masking = !masking" title="Masking on/off (M)">Masking</button>
                            </span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 oto-stimuli-row">
                        <div class="oto-stimuli">
                            <button type="button" x-on:click="stepLevel(1)" title="Louder, +5 dB (↓)"><i class="ri-arrow-down-s-fill"></i></button>
                            <button type="button" class="oto-stimuli-main" x-on:click="store(false)" :disabled="busy" title="Store threshold (Enter)">Stimuli</button>
                            <button type="button" x-on:click="stepLevel(-1)" title="Softer, −5 dB (↑)"><i class="ri-arrow-up-s-fill"></i></button>
                        </div>
                        <div class="oto-stimuli">
                            <button type="button" x-on:click="stepFrequency(-1)" title="Previous octave (←)"><i class="ri-arrow-left-s-fill"></i></button>
                            <button type="button" x-on:click="stepFrequency(1)" title="Next octave (→)"><i class="ri-arrow-right-s-fill"></i></button>
                        </div>
                        <div class="oto-stimuli">
                            <button type="button" x-on:click="stepMasking(-1)" title="Masking down (Shift+↓)"><i class="ri-arrow-down-s-fill"></i></button>
                            <button type="button" class="oto-stimuli-main" :class="{ 'oto-mask-on': masking }" x-on:click="masking = !masking" title="Masking (M)">Mask</button>
                            <button type="button" x-on:click="stepMasking(1)" title="Masking up (Shift+↑)"><i class="ri-arrow-up-s-fill"></i></button>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary py-1" x-on:click="store(true)" title="No response at this level (N, or Shift+click the chart)"><i class="ri-arrow-down-line me-1"></i>No response</button>
                        <button type="button" class="btn btn-sm btn-outline-danger py-1" x-on:click="remove()" title="Remove the point at this frequency (Delete)"><i class="ri-eraser-line me-1"></i>Remove point</button>
                    </div>
                </div>

                {{-- Channel 2: input + output (masking) --}}
                <div class="col-lg-auto d-flex gap-3 oto-channel-col">
                    <div class="oto-channel-list">
                        <div class="oto-channel-heading">Input</div>
                        <template x-for="(label, key) in inputs" :key="key">
                            <button type="button" class="oto-channel-option" :class="{ active: ch2.input === key }" :aria-pressed="(ch2.input === key) ? 'true' : 'false'" x-on:click="ch2.input = key" x-text="label"></button>
                        </template>
                    </div>
                    <div class="oto-channel-list oto-channel-grid">
                        <div class="oto-channel-heading">Output</div>
                        <template x-for="(label, key) in maskingOutputs" :key="key">
                            <button type="button" class="oto-channel-option" :class="{ active: ch2.output === key }" :aria-pressed="(ch2.output === key) ? 'true' : 'false'" x-on:click="ch2.output = key" x-text="label"></button>
                        </template>
                    </div>
                </div>
            </div>
            <p class="oto-keys fs-12 text-muted text-center mb-0 mt-2 d-none d-sm-block">
                <kbd>↓</kbd> louder · <kbd>↑</kbd> softer · <kbd>←</kbd><kbd>→</kbd> octave · <kbd>Enter</kbd> store · <kbd>N</kbd> no response · <kbd>M</kbd> mask · <kbd>Shift</kbd>+<kbd>↑</kbd><kbd>↓</kbd> mask level · <kbd>Del</kbd> remove · click the chart for half-octaves
            </p>
        </div>
    </div>

    {{-- Charts --}}
    <div>
            <div class="row g-3">
                @foreach (['right' => ['Right/FF1', 'text-danger', Ear::Right], 'left' => ['Left/FF2', 'text-primary', Ear::Left]] as $side => [$title, $tone, $ear])
                    @php($pta = $this->pta($ear))
                    <div class="col-md-6" wire:key="chart-col-{{ $side }}">
                        <div class="card mb-0 h-100">
                            <div class="card-body p-2 position-relative">
                                @if ($side === 'right')
                                    {{-- One status for the whole audiogram (points, table, chart options). --}}
                                    <span class="oto-save-status oto-save-corner" data-save-status wire:ignore data-save-ignore="curve,showTable,scale"></span>
                                @endif
                                <h5 class="text-center fs-6 fw-semibold {{ $tone }} mb-1">
                                    <span x-text="side === '{{ $side }}' ? outputs[ch1.output].label + ' - ' + inputs[ch1.input] : '{{ $title }}'">{{ $title }}</span>
                                </h5>
                                <div class="oto-chart-hit oto-aud-chart position-relative"
                                     x-on:mousemove="hoverChart('{{ $side }}', $event)" x-on:mouseleave="hover = null"
                                     x-on:click="clickChart('{{ $side }}', $event)">
                                    <div wire:key="svg-{{ $side }}">{!! $this->chart($side) !!}</div>
                                    {{-- Cursor + hover markers, drawn client-side on top of the server SVG --}}
                                    <svg class="oto-chart-cursor" viewBox="0 0 {{ $geometry['width'] }} {{ $geometry['height'] }}" aria-hidden="true" wire:ignore>
                                        {{-- <template> does not work inside <svg>, so x-show + optional chaining instead. --}}
                                        <circle x-show="marker('{{ $side }}', 'hover')" :cx="marker('{{ $side }}', 'hover')?.x ?? -50" :cy="marker('{{ $side }}', 'hover')?.y ?? -50"
                                                r="9" fill="none" stroke="#999" stroke-dasharray="2 2"></circle>
                                        <circle x-show="marker('{{ $side }}', 'cursor')" :cx="marker('{{ $side }}', 'cursor')?.x ?? -50" :cy="marker('{{ $side }}', 'cursor')?.y ?? -50"
                                                r="10" fill="rgba(31,155,216,.12)" stroke="#1f9bd8" stroke-width="2"></circle>
                                    </svg>
                                </div>
                                <div class="d-flex flex-wrap justify-content-center gap-2 mt-1 fs-13">
                                    @if ($pta['pta'] !== null)
                                        <span class="badge bg-light text-body">PTA<sub>{{ $pta['range'] }}</sub> {{ $pta['pta'] }} dB HL</span>
                                        <span class="badge bg-{{ $pta['tone'] === 'orange' ? 'warning' : $pta['tone'] }}-subtle text-{{ $pta['tone'] === 'orange' ? 'warning' : $pta['tone'] }}">{{ $pta['grade'] }} ({{ $pta['scale'] }})</span>
                                    @else
                                        <span class="text-muted fs-12">{{ $pta['scale'] }} PTA needs air thresholds at {{ HearingLossGrade::describeMissing($pta['missing']) }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                <span class="text-muted fs-12">Examiner: {{ $this->session->examiner_name ?? '—' }} · {{ $this->points->count() }} points</span>
                <div class="d-flex flex-wrap justify-content-end gap-2">
                    @php($lastUndo = end($undoStack) ?: null)
                    @php($lastRedo = end($redoStack) ?: null)
                    <div class="btn-group btn-group-sm" role="group" aria-label="History">
                        <button type="button" class="btn btn-light" wire:click="undo" @disabled(! $lastUndo)
                                title="{{ $lastUndo ? 'Undo: '.$lastUndo['label'].' (Ctrl+Z)' : 'Nothing to undo (Ctrl+Z)' }}">
                            <i class="ri-arrow-go-back-line" aria-hidden="true"></i><span class="visually-hidden">Undo</span>
                        </button>
                        <button type="button" class="btn btn-light" wire:click="redo" @disabled(! $lastRedo)
                                title="{{ $lastRedo ? 'Redo: '.$lastRedo['label'].' (Ctrl+Y)' : 'Nothing to redo (Ctrl+Y)' }}">
                            <i class="ri-arrow-go-forward-line" aria-hidden="true"></i><span class="visually-hidden">Redo</span>
                        </button>
                    </div>
                    <div class="dropdown" wire:key="copy-bc">
                        <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                                title="Copy BC: the unmasked {{ $curve }} bone conduction points to the other ear">
                            <i class="ri-file-copy-line me-1"></i>Copy BC
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <h6 class="dropdown-header">Copy unmasked {{ $curve }} BC to empty frequencies</h6>
                            @foreach (['right' => 'Right → Left', 'left' => 'Left → Right'] as $from => $direction)
                                @php($count = $this->copyBoneCount($from))
                                <button type="button" class="dropdown-item d-flex justify-content-between gap-3" wire:key="copy-bc-{{ $from }}"
                                        wire:click="copyBone('{{ $from }}')" @disabled($count === 0)>
                                    <span>{{ $direction }}</span><span class="text-muted">{{ $count }} {{ str('point')->plural($count) }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                    @foreach (['air' => ['AC', 'air conduction'], 'bone' => ['BC', 'bone conduction']] as $conduction => [$short, $long])
                        <div class="dropdown" wire:key="del-{{ $conduction }}">
                            <button type="button" class="btn btn-sm btn-light text-danger dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                                    title="Delete {{ $short }}: the whole {{ $curve }} {{ $long }} curve">
                                <i class="ri-eraser-line me-1"></i>Delete {{ $short }}
                            </button>
                            <div class="dropdown-menu dropdown-menu-end">
                                <h6 class="dropdown-header">Delete {{ $curve }} {{ $long }}</h6>
                                @foreach (['right' => 'Right', 'left' => 'Left', 'both' => 'Both ears'] as $ears => $earLabel)
                                    @php($count = $this->curveCount($conduction, $ears))
                                    <button type="button" class="dropdown-item d-flex justify-content-between gap-3" wire:key="del-{{ $conduction }}-{{ $ears }}"
                                            wire:click="deleteConduction('{{ $conduction }}', '{{ $ears }}')" @disabled($count === 0)>
                                        <span>{{ $earLabel }}</span><span class="text-muted">{{ $count }} {{ str('point')->plural($count) }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <button type="button" class="btn btn-sm btn-light" wire:click="$toggle('showTable')">
                        <i class="ri-table-line me-1"></i>{{ $showTable ? 'Hide' : 'Show' }} quick-entry table
                    </button>
                    <button type="button" class="btn btn-sm btn-light text-danger"
                            x-on:click="otoConfirm('Clear all {{ $curve }} points?', 'Both ears, this session only.', 'Clear').then(ok => ok && $wire.clearCurve())">
                        <i class="ri-delete-bin-line me-1"></i>Clear {{ $curve }}
                    </button>
                </div>
            </div>
    </div>

    {{-- Toolbar: curve type, hearing-loss scale, counseling overlays, chart options. One row:
         labels fold to icons when the row is short (see .oto-aud-toolbar in app.css). --}}
    <div class="card oto-aud-toolbar mt-3 mb-0">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center column-gap-3 row-gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="oto-toolbar-label" id="aud-curve-label">Test symbols</span>
                <div class="btn-group btn-group-sm" role="group" aria-labelledby="aud-curve-label">
                    @foreach (CurveType::cases() as $case)
                        <button type="button" wire:key="curve-{{ $case->value }}" wire:click="$set('curve', '{{ $case->value }}')" aria-pressed="{{ $curve === $case->value ? 'true' : 'false' }}"
                                @class(['btn d-inline-flex align-items-center gap-1', 'btn-primary' => $curve === $case->value, 'btn-light' => $curve !== $case->value])>
                            <svg width="14" height="14" viewBox="-10 -10 20 20" aria-hidden="true">{!! AudiogramChart::glyph(Ear::Right, Conduction::Air, $case, false, $curve === $case->value ? '#fff' : null) !!}</svg>
                            {{ $case === CurveType::Tinnitus ? 'Tinnitus' : $case->value }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="oto-toolbar-label" id="aud-scale-label" title="Hearing-loss scale">Scale</span>
                <div class="btn-group btn-group-sm" role="group" aria-labelledby="aud-scale-label">
                    @foreach (HearingScale::cases() as $case)
                        <button type="button" wire:key="scale-{{ $case->value }}" wire:click="$set('scale', '{{ $case->value }}')"
                                title="{{ $case->label() }}: {{ $case->fullName() }} · PTA {{ $case->rangeLabel(true) }}" aria-pressed="{{ $scale === $case->value ? 'true' : 'false' }}"
                                @class(['btn', 'btn-primary' => $scale === $case->value, 'btn-light' => $scale !== $case->value])>{{ $case->label() }}</button>
                    @endforeach
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="oto-toolbar-label" id="aud-overlay-label" title="Counseling overlays">Overlays</span>
                <div class="d-flex flex-wrap gap-1" role="group" aria-labelledby="aud-overlay-label">
                    @foreach ($this::OVERLAYS as $key => [$label, $icon])
                        <button type="button" wire:key="ov-{{ $key }}" wire:click="toggleOverlay('{{ $key }}')" aria-pressed="{{ in_array($key, $overlays, true) ? 'true' : 'false' }}"
                                title="{{ $label }}" @class(['btn btn-sm', 'btn-warning text-dark' => in_array($key, $overlays, true), 'btn-light' => ! in_array($key, $overlays, true)])>
                            <i class="{{ $icon }} oto-tb-icon"></i><span class="oto-tb-text oto-tb-overlay">{{ $label }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            @php($chartOptions = (int) $hf + (int) $hideUnmasked + (int) $offsetBone)
            <div class="dropdown ms-auto">
                {{-- wire:ignore.self: Livewire re-renders after each switch; keep the menu open. --}}
                <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Chart options" wire:ignore.self>
                    <i class="ri-settings-3-line oto-tb-icon"></i><span class="oto-tb-text oto-tb-options">Chart options</span>
                    @if ($chartOptions)<span class="badge rounded-pill bg-primary ms-1">{{ $chartOptions }}</span>@endif
                </button>
                <div class="dropdown-menu dropdown-menu-end p-3 oto-chart-options" wire:ignore.self>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="opt-hf" wire:model.live="hf">
                        <label class="form-check-label" for="opt-hf">HF audiogram (to 20 kHz)</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="opt-hide" wire:model.live="hideUnmasked">
                        <label class="form-check-label" for="opt-hide">Hide unmasked where masked exist</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="opt-offset" wire:model.live="offsetBone">
                        <label class="form-check-label" for="opt-offset">Offset bone symbols</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Quick-entry table: type exact dB values ("120 NR" for no response, empty to delete) --}}
    @if ($showTable)
        <div class="card mt-3 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title mb-0">Quick entry — {{ $curve === 'tinnitus' ? 'Tinnitus' : $curve }} (dB HL)</h6>
                <span class="fs-12 text-muted">Tab between cells. Type <code>120 NR</code> for no response; clear a cell to delete it.</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0 oto-quick-table">
                    <thead class="bg-body-tertiary">
                        <tr>
                            <th scope="col" class="text-nowrap">Hz</th>
                            @foreach ($frequencies as $f)
                                <th scope="col" class="text-center" wire:key="qh-{{ $f }}">{{ $f >= 1000 ? ($f / 1000).'k' : $f }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this::ROWS as $rowKey => [$label, $rowEar])
                            <tr wire:key="qr-{{ $rowKey }}">
                                <th scope="row" @class(['text-nowrap fw-medium', 'text-danger' => in_array($rowEar, ['right', 'ff1']), 'text-primary' => in_array($rowEar, ['left', 'ff2'])])>{{ $label }}</th>
                                @foreach ($frequencies as $f)
                                    <td class="p-0" wire:key="qc-{{ $rowKey }}-{{ $f }}-{{ $curve }}">
                                        <input type="text" inputmode="numeric" value="{{ $this->cell($rowKey, $f) }}"
                                               aria-label="{{ $label }} {{ $f }} Hz"
                                               @class(['form-control form-control-sm border-0 text-center rounded-0', 'is-invalid' => $errors->has("cell.{$rowKey}.{$f}")])
                                               x-on:change="$wire.setCell('{{ $rowKey }}', {{ $f }}, $event.target.value)"
                                               x-on:keydown.enter.prevent="$event.target.blur()">
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Symbol legend (as printed by the Diagnostic Suite) --}}
    <x-audiogram-legend class="mt-3" />
</div>
