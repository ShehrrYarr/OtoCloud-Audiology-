<?php

use App\Audiology\AbrNorms;
use App\Charts\AbrChart;
use App\DeviceTests\AbrReading;
use App\DeviceTests\AbrTrace;
use App\DeviceTests\DeviceResults;
use App\DeviceTests\DeviceTestReview;
use App\Models\AudiologySession;
use App\Models\DeviceTest;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/* ABR curves from the Sentiero, both ears side by side: check the wave marks, say what was seen. */
new class extends Component {
    #[Locked]
    public int $sessionId;

    public function mount(AudiologySession $session): void
    {
        $this->authorize('update', $session->patient);
        $this->sessionId = $session->id;
    }

    #[Computed]
    public function results(): DeviceResults
    {
        return DeviceResults::forSession(AudiologySession::findOrFail($this->sessionId));
    }

    public function mark(int $test, int $trace, string $wave, ?float $ms): void
    {
        $this->review()->mark($this->test($test), $trace, $wave, $ms);
    }

    /** From the table: puts the mark where this wave is expected, to be fine-tuned from there. */
    public function addMark(int $test, int $trace, string $wave): void
    {
        abort_unless(in_array($wave, AbrTrace::WAVES, true), 400);
        $test = $this->test($test);
        $this->review()->mark($test, $trace, $wave, $this->results->reading($test)->expected($trace, $wave));
    }

    public function status(int $test, int $trace, string $status): void
    {
        $this->review()->status($this->test($test), $trace, $status ?: null);
    }

    public function show(int $test, int $trace, bool $shown): void
    {
        $this->review()->show($this->test($test), $trace, $shown);
    }

    public function stimulus(int $test, string $stimulus): void
    {
        $this->review()->stimulus($this->test($test), $stimulus);
        unset($this->results); // the choice can count for the other ear too
    }

    public function age(int $test, string $age): void
    {
        abort_unless($age === '' || isset(AbrNorms::AGES[$age]), 400);
        $this->review()->set($this->test($test), 'age', $age ?: null);
    }

    public function result(int $test, string $result): void
    {
        abort_unless($result === '' || isset(DeviceTest::RESULTS[$result]), 400);
        $this->review()->set($this->test($test), 'result', $result ?: null);
    }

    public function zoom(int $test, int $steps): void
    {
        $this->review()->zoom($this->test($test), $steps);
    }

    /** One curve taller (1), lower (-1) or back to normal (0). */
    public function height(int $test, int $trace, int $steps): void
    {
        $this->review()->height($this->test($test), $trace, max(-1, min(1, $steps)));
    }

    public function resetMarks(int $test): void
    {
        $this->review()->resetMarks($this->test($test));
    }

    public function choose(string $ear, string $test): void
    {
        abort_unless(in_array($ear, ['right', 'left'], true), 400);
        $this->review()->choose($this->results, 'abr', $ear, $test === '' ? null : $this->test((int) $test, $ear));
    }

    private function review(): DeviceTestReview
    {
        return app(DeviceTestReview::class);
    }

    private function test(int $id, ?string $ear = null): DeviceTest
    {
        $tests = $ear ? $this->results->tests('abr', $ear) : $this->results->tests('abr', 'right')->concat($this->results->tests('abr', 'left'));

        return $tests->firstWhere('id', $id) ?? abort(404);
    }

    /** Every action re-reads the tests for the next drawing. */
    public function rendering(): void
    {
        unset($this->results);
    }
}; ?>

@php
    $results = $this->results;
    $readings = $results->abr();
@endphp

<div class="card mb-0 oto-abr-tab" x-data="{ norms: { I: true, III: true, V: true } }" :class="Object.keys(norms).filter(w => ! norms[w]).map(w => 'hide-norm-' + w)">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
            <h5 class="card-title mb-1">ABR from the Sentiero</h5>
            <p class="text-muted fs-12 mb-0">Drag a mark along its curve, or choose a wave and click on a curve. Only confirmed marks are printed.</p>
        </div>
        <span class="oto-save-status" data-save-status wire:ignore></span>
        <div class="d-flex align-items-center gap-2 fs-13" role="group" aria-label="Normal range">
            <span class="oto-norm-swatch" aria-hidden="true"></span>Normal range
            @foreach (['I', 'III', 'V'] as $wave)
                <label class="form-check mb-0" wire:key="norm-{{ $wave }}"><input class="form-check-input" type="checkbox" x-model="norms.{{ $wave }}"> {{ $wave }}</label>
            @endforeach
        </div>
    </div>
    <div class="card-body">
        <div class="row g-4">
            @foreach (['right' => 'Right', 'left' => 'Left'] as $ear => $earLabel)
                @php
                    $tests = $results->tests('abr', $ear);
                    $reading = $readings[$ear] ?? null;
                @endphp
                <div class="col-xl-6" wire:key="abr-{{ $ear }}">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h6 @class(['fw-semibold mb-0', 'text-danger' => $ear === 'right', 'text-primary' => $ear === 'left'])>{{ $earLabel }}</h6>
                        @if ($tests->isNotEmpty())
                            <x-device-test-picker :tests="$tests" :printed="$reading?->test" :ear="$ear" />
                        @endif
                    </div>

                    @if (! $reading)
                        <div class="oto-abr-empty text-muted fs-13">{{ $tests->isEmpty() ? 'No ABR for this ear in this session.' : 'Nothing is printed for this ear. Choose a test above to see it.' }}</div>
                    @else
                        @php
                            $id = $reading->test->id;
                            $traces = $reading->traces();
                            $unconfirmed = collect($reading->shown())->contains(fn ($t) => collect($t->marks)->contains('confirmed', false));
                            $reviewed = collect($reading->test->review_json['traces'] ?? [])->contains(fn ($t) => isset($t['marks']) || isset($t['status']));
                        @endphp
                        <div x-data="abrMarks({{ $id }})" wire:key="abr-test-{{ $id }}">
                            <div class="row g-2 mb-2 fs-13">
                                <div class="col-sm-4">
                                    <label class="form-label fs-12 text-muted mb-1" for="stim-{{ $id }}">Stimulus</label>
                                    <select id="stim-{{ $id }}" class="form-select form-select-sm" x-on:change="$event.target.value && $wire.stimulus({{ $id }}, $event.target.value)">
                                        @if (! $reading->stimulus()) <option value="">Choose…</option> @endif
                                        @foreach (AbrReading::STIMULI as $value => $label)
                                            <option value="{{ $value }}" @selected($reading->stimulus() === $value) wire:key="st-{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label fs-12 text-muted mb-1" for="age-{{ $id }}">Normal range for</label>
                                    <select id="age-{{ $id }}" class="form-select form-select-sm" x-on:change="$wire.age({{ $id }}, $event.target.value)">
                                        @foreach (AbrNorms::AGES as $value => $label)
                                            <option value="{{ $value }}" @selected($reading->ageGroup() === $value) wire:key="ag-{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-sm-4 d-flex flex-column justify-content-end text-muted fs-12">
                                    <span>{{ (float) $reading->rate() }} per second{{ $reading->polarity() ? ' · '.$reading->polarity() : '' }}</span>
                                    <span>Averages {{ $reading->averages() }}</span>
                                </div>
                            </div>

                            @if ($reading->isQuick())
                                <x-device-test-result :test="$reading->test" what="QuickABR" />
                            @endif

                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Wave to place on the {{ $ear }} ear">
                                    @foreach (AbrTrace::WAVES as $wave)
                                        <button type="button" class="btn btn-outline-secondary" :class="wave === '{{ $wave }}' && 'active'" :aria-pressed="wave === '{{ $wave }}'" x-on:click="wave = '{{ $wave }}'" wire:key="w-{{ $wave }}">{{ $wave }}</button>
                                    @endforeach
                                </div>
                                <button type="button" class="btn btn-sm btn-light text-danger" x-show="picked" x-cloak x-on:click="remove()"><i class="ri-delete-bin-line me-1"></i>Remove <span x-text="picked?.wave"></span></button>
                                <span class="fs-13 text-muted oto-abr-readout" x-text="readout" aria-live="off"></span>
                                <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Height of all curves">
                                    <button type="button" class="btn btn-light" wire:click="zoom({{ $id }}, -1)" title="All curves lower" aria-label="All curves lower"><i class="ri-zoom-out-line"></i></button>
                                    <button type="button" class="btn btn-light" wire:click="zoom({{ $id }}, 1)" title="All curves taller" aria-label="All curves taller"><i class="ri-zoom-in-line"></i></button>
                                </div>
                                @if ($reviewed)
                                    <button type="button" class="btn btn-sm btn-light" x-on:click="otoConfirm('Go back to the Sentiero\'s marks?', 'The marks and choices you made for the {{ $ear }} ear will be removed.', 'Go back').then(ok => ok && $wire.resetMarks({{ $id }}))">Sentiero's marks</button>
                                @endif
                            </div>

                            <div class="oto-chart-frame oto-abr-frame" x-on:pointerdown="grab($event)" x-on:click="place($event)" x-on:pointermove="hover($event)" x-on:pointerleave="! drag && (readout = '')" x-on:focusin="pick($event)" x-on:keydown="key($event)">
                                @if ($reading->shown() === [])
                                    <p class="text-muted fs-13 text-center py-5 mb-0">All curves are switched off below.</p>
                                @else
                                    {!! (new AbrChart($reading, ['interactive' => true]))->render() !!}
                                @endif
                            </div>
                            @if ($unconfirmed)
                                <p class="fs-12 text-muted mt-2 mb-0"><strong>V?</strong> was suggested by the Sentiero. It counts after you move it, or choose Seen or Doubtful below.</p>
                            @endif

                            <div class="table-responsive mt-3">
                                <table class="table table-sm table-bordered align-middle text-center mb-0 oto-abr-table fs-12">
                                    <thead class="bg-body-tertiary">
                                        <tr>
                                            <th scope="col" rowspan="2" class="text-start">Level</th>
                                            <th scope="col" rowspan="2">Wave V</th>
                                            <th scope="colgroup" colspan="3">Wave <span class="text-muted fw-normal fs-11">ms / µVpp</span></th>
                                            <th scope="colgroup" colspan="3">Interpeaks <span class="text-muted fw-normal fs-11">ms</span></th>
                                        </tr>
                                        <tr>@foreach (['I', 'III', 'V', 'I–III', 'I–V', 'III–V'] as $head)<th scope="col" wire:key="h-{{ $loop->index }}">{{ $head }}</th>@endforeach</tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($traces as $trace)
                                            <tr @class(['opacity-50' => $trace->hidden]) wire:key="tr-{{ $id }}-{{ $trace->index }}">
                                                <th scope="row" class="text-start text-nowrap">
                                                    <label class="form-check mb-0"><input type="checkbox" class="form-check-input" @checked(! $trace->hidden) x-on:change="$wire.show({{ $id }}, {{ $trace->index }}, $event.target.checked)" aria-label="Show and print {{ $trace->level }} dB"> {{ $trace->level }} dB</label>
                                                    @unless ($trace->hidden)
                                                        <div class="oto-abr-height" role="group" aria-label="Height of the {{ $trace->level }} dB curve">
                                                            <button type="button" wire:click="height({{ $id }}, {{ $trace->index }}, -1)" @disabled($trace->stretch <= min(DeviceTestReview::HEIGHTS)) title="This curve lower" aria-label="{{ $trace->level }} dB curve lower"><i class="ri-subtract-line"></i></button>
                                                            <button type="button" wire:click="height({{ $id }}, {{ $trace->index }}, 0)" @disabled($trace->stretch == 1) title="Back to the normal height" aria-label="{{ $trace->level }} dB curve back to the normal height, now ×{{ $trace->stretch }}">×{{ $trace->stretch }}</button>
                                                            <button type="button" wire:click="height({{ $id }}, {{ $trace->index }}, 1)" @disabled($trace->stretch >= max(DeviceTestReview::HEIGHTS)) title="This curve taller" aria-label="{{ $trace->level }} dB curve taller"><i class="ri-add-line"></i></button>
                                                        </div>
                                                    @endunless
                                                </th>
                                                <td class="p-0">
                                                    <select class="form-select form-select-sm border-0 rounded-0" aria-label="Wave V at {{ $trace->level }} dB" x-on:change="$wire.status({{ $id }}, {{ $trace->index }}, $event.target.value)">
                                                        <option value="">—</option>
                                                        @foreach (AbrTrace::STATUSES as $value => $label)
                                                            <option value="{{ $value }}" @selected($trace->status === $value) wire:key="s-{{ $value }}">{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                @foreach (['I', 'III', 'V'] as $wave)
                                                    <td class="text-nowrap" wire:key="c-{{ $wave }}">
                                                        @if ($text = $trace->waveText($wave))
                                                            {{ $text }}
                                                        @elseif (! $trace->hidden && ! isset($trace->marks[$wave]))
                                                            <button type="button" class="btn btn-sm btn-link p-0 text-muted" wire:click="addMark({{ $id }}, {{ $trace->index }}, '{{ $wave }}')" aria-label="Place wave {{ $wave }} at {{ $trace->level }} dB"><i class="ri-add-line"></i></button>
                                                        @else
                                                            <span class="text-muted">{{ isset($trace->marks[$wave]) ? '?' : '' }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                                @foreach ([['I', 'III'], ['I', 'V'], ['III', 'V']] as [$a, $b])
                                                    <td wire:key="b-{{ $a }}{{ $b }}">{{ ($gap = $trace->between($a, $b)) !== null ? number_format($gap, 2) : '' }}</td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="fs-12 text-muted mt-3 mb-0">Normal range: PATH MEDICAL, insert earphones, up to 80 dB nHL.</p>
    </div>
</div>
