<?php

use App\Audiology\Jerger;
use App\Audiology\TympCurve;
use App\Audiology\TympRanges;
use App\Charts\TympanogramChart;
use App\Models\AcousticReflex;
use App\Models\AudiologySession;
use App\Models\TympanometryRecord;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * IMP: manual tympanometry (226 / 678 / 1000 Hz probe) with a generated or
 * hand-edited trace, Jerger type helper and acoustic reflex thresholds.
 * Values save as each field is left.
 */
new class extends Component {
    #[Locked]
    public int $sessionId;

    public int $probe = 226;

    /** @var array<string, array{volume_ml: ?string, pressure_dapa: ?string, compliance_ml: ?string, gradient_dapa: ?string, jerger_type: ?string}> */
    public array $values = [];

    /** Ears whose trace is in click-to-edit mode. @var list<string> */
    public array $editingTrace = [];

    public function mount(AudiologySession $session): void
    {
        $this->authorize('update', $session->patient);
        $this->sessionId = $session->id;

        $first = $session->tympanometryRecords()->orderBy('probe_hz')->first();
        $this->probe = $first?->probe_hz ?? 226;
        $this->loadValues();
    }

    #[Computed]
    public function session(): AudiologySession
    {
        return AudiologySession::findOrFail($this->sessionId);
    }

    #[Computed]
    public function records()
    {
        return $this->session->tympanometryRecords()->where('probe_hz', $this->probe)->get()->keyBy('ear');
    }

    #[Computed]
    public function reflexes()
    {
        return $this->session->acousticReflexes()->get()
            ->keyBy(fn (AcousticReflex $r) => "{$r->ear}.{$r->mode}.{$r->frequency_hz}");
    }

    public function chart(string $ear): string
    {
        return (new TympanogramChart($ear, $this->records->get($ear), ['age' => $this->session->patientAge(), 'id' => "tymp-{$this->sessionId}-{$ear}"]))->render();
    }

    public function suggestedType(string $ear): ?string
    {
        return $this->records->get($ear)?->suggestedType($this->session->patientAge());
    }

    public function updatedProbe(): void
    {
        abort_unless(in_array($this->probe, TympanometryRecord::PROBE_TONES, true), 400);
        $this->editingTrace = [];
        unset($this->records);
        $this->loadValues();
    }

    public function updatedValues($value, string $key): void
    {
        [$ear] = explode('.', $key);
        abort_unless(in_array($ear, ['right', 'left'], true), 400);
        $this->saveEar($ear);
    }

    public function saveEar(string $ear): void
    {
        $validated = validator($this->values[$ear] ?? [], [
            'volume_ml' => ['nullable', 'numeric', 'between:0,9.99'],
            'pressure_dapa' => ['nullable', 'integer', 'between:-600,400'],
            'compliance_ml' => ['nullable', 'numeric', 'between:0,9.99'],
            'gradient_dapa' => ['nullable', 'integer', 'between:0,600'],
            'jerger_type' => ['nullable', Rule::in(array_keys(Jerger::TYPES))],
        ], [], [
            'volume_ml' => 'volume', 'pressure_dapa' => 'pressure', 'compliance_ml' => 'compliance', 'gradient_dapa' => 'gradient',
        ]);

        if ($validated->fails()) {
            foreach ($validated->errors()->messages() as $field => $messages) {
                $this->addError("values.{$ear}.{$field}", $messages[0]);
            }

            return;
        }

        $this->resetErrorBag("values.{$ear}.*");
        $data = array_map(fn ($v) => $v === '' ? null : $v, $validated->validated());

        $record = TympanometryRecord::firstOrNew([
            'audiology_session_id' => $this->sessionId,
            'probe_hz' => $this->probe,
            'ear' => $ear,
        ]);

        if (! $record->exists && collect($data)->filter(fn ($v) => $v !== null)->isEmpty()) {
            return;
        }

        $record->fill([
            ...$data,
            'patient_id' => $this->session->patient_id,
            'recorded_at' => $record->recorded_at ?? $this->session->session_datetime,
        ]);

        // A hand-edited trace no longer matches new numbers: fall back to the generated one.
        if ($record->isDirty(['pressure_dapa', 'compliance_ml', 'gradient_dapa']) && ! in_array($ear, $this->editingTrace, true)) {
            $record->curve_points_json = null;
        }

        $record->save();
        unset($this->records);
    }

    public function toggleTraceEdit(string $ear): void
    {
        $this->editingTrace = in_array($ear, $this->editingTrace, true)
            ? array_values(array_diff($this->editingTrace, [$ear]))
            : [...$this->editingTrace, $ear];
    }

    /** Click-to-edit trace: lift/lower the curve around the clicked pressure. */
    public function editTrace(string $ear, float $pressure, float $compliance): void
    {
        abort_unless(in_array($ear, $this->editingTrace, true), 400);
        $record = $this->records->get($ear);
        abort_unless($record, 404);

        $pressure = (int) (round(max(TympCurve::FROM, min(TympCurve::TO, $pressure)) / TympCurve::STEP) * TympCurve::STEP);
        $compliance = round(max(0, min(3.3, $compliance)), 3);

        $curve = $record->curve_points_json ?: TympCurve::generate(
            $record->pressure_dapa, $record->compliance_ml !== null ? (float) $record->compliance_ml : 0.0, $record->gradient_dapa);

        if ($curve === []) {
            $curve = TympCurve::generate(0, 0.0, 100);
        }

        // Blend neighbours within ±40 daPa so the edit stays smooth.
        $curve = array_map(function ($point) use ($pressure, $compliance) {
            $distance = abs($point[0] - $pressure);
            if ($distance > 40) {
                return $point;
            }
            $weight = 1 - $distance / 50;

            return [$point[0], round($point[1] * (1 - $weight) + $compliance * $weight, 3)];
        }, $curve);

        $record->update(['curve_points_json' => $curve]);
        unset($this->records);
    }

    public function resetTrace(string $ear): void
    {
        $this->records->get($ear)?->update(['curve_points_json' => null]);
        unset($this->records);
    }

    /** "85", "NR"/"absent" or empty. */
    public function setReflex(string $ear, string $mode, int $frequency, string $value): void
    {
        abort_unless(in_array($ear, ['right', 'left'], true) && in_array($mode, ['ipsi', 'contra'], true)
            && in_array($frequency, AcousticReflex::FREQUENCIES, true), 400);

        $value = strtolower(trim($value));
        $key = "reflex.{$ear}.{$mode}.{$frequency}";
        $match = ['audiology_session_id' => $this->sessionId, 'ear' => $ear, 'mode' => $mode, 'frequency_hz' => $frequency];

        if ($value === '') {
            AcousticReflex::where($match)->get()->each->delete();
        } elseif (in_array($value, ['nr', 'absent', 'a', '-'], true)) {
            AcousticReflex::updateOrCreate($match, ['threshold_db' => null, 'absent' => true]);
        } elseif (preg_match('/^\d{2,3}$/', $value) && (int) $value <= 130) {
            AcousticReflex::updateOrCreate($match, ['threshold_db' => (int) $value, 'absent' => false]);
        } else {
            $this->addError($key, 'Enter a level in dB (e.g. 95) or NR.');

            return;
        }

        $this->resetErrorBag($key);
        unset($this->reflexes);
    }

    private function loadValues(): void
    {
        $this->resetValidation();

        foreach (['right', 'left'] as $ear) {
            $record = $this->session->tympanometryRecords()->where('probe_hz', $this->probe)->where('ear', $ear)->first();
            $this->values[$ear] = [
                'volume_ml' => $record?->volume_ml !== null ? (string) $record->volume_ml : '',
                'pressure_dapa' => $record?->pressure_dapa !== null ? (string) $record->pressure_dapa : '',
                'compliance_ml' => $record?->compliance_ml !== null ? (string) $record->compliance_ml : '',
                'gradient_dapa' => $record?->gradient_dapa !== null ? (string) $record->gradient_dapa : '',
                'jerger_type' => $record?->jerger_type ?? '',
            ];
        }
    }
}; ?>

@php
    $geometry = TympanogramChart::geometry();
    $age = $this->session->patientAge();
@endphp
<div class="oto-imp"
     x-data="{
        geometry: @js($geometry),
        editTrace(ear, event) {
            const svg = event.currentTarget.querySelector('svg');
            if (!svg) return;
            const g = this.geometry, r = svg.getBoundingClientRect(), k = g.width / r.width;
            const x = (event.clientX - r.left) * k, y = (event.clientY - r.top) * k;
            const p = g.minP + (x - g.left) / g.plotWidth * (g.maxP - g.minP);
            const ml = g.maxMl - (y - g.top) / g.plotHeight * (g.maxMl - g.minMl);
            $wire.editTrace(ear, p, ml);
        },
     }">
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center column-gap-3 row-gap-1 py-2 px-3">
            <span class="fw-semibold fs-13">Probe tone</span>
            <div class="btn-group" role="group" aria-label="Probe tone">
                @foreach (TympanometryRecord::PROBE_TONES as $tone)
                    <button type="button" wire:key="probe-{{ $tone }}" wire:click="$set('probe', {{ $tone }})"
                            @class(['btn btn-sm', 'btn-primary' => $probe === $tone, 'btn-light' => $probe !== $tone])>{{ $tone }} Hz</button>
                @endforeach
            </div>
            @if ($probe !== 226)
                <span class="fs-12 text-muted">High-frequency probe (infants): Jerger types are only suggested for 226 Hz.</span>
            @endif
            <span class="oto-save-status ms-auto" data-save-status wire:ignore data-save-ignore="probe,toggleTraceEdit,editingTrace"></span>
        </div>
    </div>

    <div class="row g-3">
        @foreach (['right' => ['text-danger', 'ri-arrow-left-s-line'], 'left' => ['text-primary', 'ri-arrow-right-s-line']] as $ear => [$tone])
            @php
                $record = $this->records->get($ear);
                $suggested = $this->suggestedType($ear);
                $editing = in_array($ear, $editingTrace, true);
            @endphp
            <div class="col-xl-6" wire:key="imp-{{ $ear }}-{{ $probe }}">
                <div class="card mb-0 h-100">
                    <div class="card-body p-2">
                        <h5 class="text-center fs-6 fw-semibold {{ $tone }} mb-1">{{ ucfirst($ear) }} · Tymp {{ $probe }} Hz</h5>

                        <div @class(['position-relative oto-imp-chart', 'oto-trace-edit' => $editing]) @if ($editing) x-on:click="editTrace('{{ $ear }}', $event)" @endif>
                            {!! $this->chart($ear) !!}
                        </div>

                        {{-- The four values in one row (2 × 2 on narrow screens). --}}
                        <div class="row g-2 mt-1 oto-tymp-values">
                            @foreach ([['volume_ml', 'Volume (ml)', '0.01'], ['pressure_dapa', 'Pressure (daPa)', '1'], ['compliance_ml', 'Compliance (ml)', '0.01'], ['gradient_dapa', 'Gradient (daPa)', '1']] as [$field, $label, $step])
                                <div class="col-6 col-sm-3" wire:key="tv-{{ $ear }}-{{ $field }}">
                                    <label for="tv-{{ $ear }}-{{ $field }}" class="form-label fs-12 fw-semibold text-muted text-nowrap mb-0">{{ $label }}</label>
                                    <input type="number" id="tv-{{ $ear }}-{{ $field }}" step="{{ $step }}" wire:model.blur="values.{{ $ear }}.{{ $field }}"
                                           class="form-control form-control-sm text-end fw-semibold {{ $tone }} @error("values.{$ear}.{$field}") is-invalid @enderror">
                                    @error("values.{$ear}.{$field}") <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endforeach
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                            @if ($suggested)
                                <span class="badge bg-info-subtle text-info" title="{{ $record->typeText($age, $suggested) }}">Suggested: Type {{ $suggested }}</span>
                            @endif
                            <select wire:model.live="values.{{ $ear }}.jerger_type" class="form-select form-select-sm oto-tymp-type" aria-label="{{ ucfirst($ear) }} Jerger type">
                                <option value="">Type: {{ $suggested ? 'auto ('.$suggested.')' : 'auto' }}</option>
                                @foreach (Jerger::TYPES as $type => $description)
                                    @php($option = $record?->typeText($age, $type) ?? $description)
                                    <option value="{{ $type }}" wire:key="jt-{{ $ear }}-{{ $type }}">{{ str_starts_with($option, "Type {$type} ") ? $option : "Type {$type} — {$option}" }}</option>
                                @endforeach
                            </select>
                            @if ($record)
                                <div class="ms-auto d-flex gap-2">
                                    <button type="button" wire:click="toggleTraceEdit('{{ $ear }}')" @class(['btn btn-sm', 'btn-warning text-dark' => $editing, 'btn-light' => ! $editing])>
                                        <i class="ri-edit-2-line me-1"></i>{{ $editing ? 'Done editing' : 'Edit trace' }}
                                    </button>
                                    @if ($record->curve_points_json)
                                        <button type="button" class="btn btn-sm btn-light" wire:click="resetTrace('{{ $ear }}')" title="Back to the generated curve"><i class="ri-refresh-line"></i></button>
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if ($text = $record?->typeText($age))
                            <p class="fs-13 mt-2 mb-0"><span class="text-muted">Meaning:</span> {{ $text }}</p>
                        @endif
                        @if ($editing)
                            <p class="fs-12 text-muted mt-2 mb-0">Click on the chart to pull the trace to that point.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Acoustic reflexes --}}
    <div class="card mt-3 mb-0">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
            <h6 class="card-title mb-0">Acoustic reflex thresholds (dB HL)</h6>
            <span class="fs-12 text-muted">Type a level, or <code>NR</code> when absent. Clear a cell to delete it.</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0 text-center">
                <thead class="bg-body-tertiary">
                    <tr>
                        <th scope="col" class="text-start">Probe ear</th>
                        <th scope="col">Stimulus</th>
                        @foreach (AcousticReflex::FREQUENCIES as $f)
                            <th scope="col" wire:key="rh-{{ $f }}">{{ $f >= 1000 ? ($f / 1000).' kHz' : $f.' Hz' }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (['right', 'left'] as $ear)
                        @foreach (['ipsi' => 'Ipsi', 'contra' => 'Contra'] as $mode => $modeLabel)
                            <tr wire:key="rr-{{ $ear }}-{{ $mode }}">
                                @if ($loop->first)
                                    <th scope="rowgroup" rowspan="2" @class(['text-start', 'text-danger' => $ear === 'right', 'text-primary' => $ear === 'left'])>{{ ucfirst($ear) }}</th>
                                @endif
                                <td class="text-muted">{{ $modeLabel }}</td>
                                @foreach (AcousticReflex::FREQUENCIES as $f)
                                    @php($reflex = $this->reflexes->get("{$ear}.{$mode}.{$f}"))
                                    <td class="p-0" wire:key="rc-{{ $ear }}-{{ $mode }}-{{ $f }}">
                                        <input type="text" value="{{ $reflex ? ($reflex->absent ? 'NR' : $reflex->threshold_db) : '' }}"
                                               aria-label="{{ $ear }} {{ $mode }} {{ $f }} Hz"
                                               @class(['form-control form-control-sm border-0 text-center rounded-0', 'is-invalid' => $errors->has("reflex.{$ear}.{$mode}.{$f}")])
                                               x-on:change="$wire.setReflex('{{ $ear }}', '{{ $mode }}', {{ $f }}, $event.target.value)"
                                               x-on:keydown.enter.prevent="$event.target.blur()">
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Reference table from the clinic's printed sheet. --}}
    <div class="card mt-3 mb-0">
        <div class="card-body p-3 text-center">
            <h6 class="fw-semibold mb-2">{{ TympRanges::TITLE }}</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-2 mx-auto oto-tymp-ranges">
                    <thead class="bg-body-tertiary">
                        <tr>
                            <td></td>
                            @foreach (TympRanges::GROUPS as $group)
                                <th scope="col" wire:key="nr-{{ $loop->index }}">{{ $group }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (TympRanges::ROWS as $measure => $values)
                            <tr wire:key="nr-row-{{ $measure }}">
                                <th scope="row" class="text-start">{{ $measure }}</th>
                                @foreach ($values as $value)
                                    <td class="text-nowrap" wire:key="nr-{{ $measure }}-{{ $loop->index }}">{{ $value }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="fs-13">{{ TympRanges::REFERENCE }}</div>
            @if ($probe !== 226)
                <div class="fs-12 text-muted mt-1">These ranges are for the 226 Hz probe tone.</div>
            @endif
        </div>
    </div>
</div>
