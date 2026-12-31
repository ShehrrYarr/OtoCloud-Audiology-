<?php

use App\Models\AudiologySession;
use App\Reports\ReportContext;
use App\Reports\WrittenReport;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/*
 * Page 1 of the clinical report, in print order. Result sentences come from the
 * saved results and can be reworded; each box saves when it is left.
 */
new class extends Component {
    #[Locked]
    public int $sessionId;

    public function mount(AudiologySession $session): void
    {
        $this->authorize('update', $session->patient);
        $this->sessionId = $session->id;
    }

    #[Computed]
    public function session(): AudiologySession
    {
        return AudiologySession::findOrFail($this->sessionId);
    }

    #[Computed]
    public function written(): WrittenReport
    {
        return new WrittenReport(ReportContext::forSession($this->session));
    }

    /** Saves one box. Returns the text of every line, or null when refused. */
    public function saveLine(string $key, ?string $text, ?array $checks = null): ?array
    {
        abort_unless(isset($this->written->lines()[$key]), 400);
        $this->resetErrorBag("line.{$key}");

        if (mb_strlen((string) $text) > WrittenReport::MAX_LENGTH) {
            $this->addError("line.{$key}", 'Please keep this under '.number_format(WrittenReport::MAX_LENGTH).' characters.');

            return null;
        }

        return $this->store($key, (string) $text, $checks);
    }

    public function useAutomatic(string $key): array
    {
        abort_unless(isset($this->written->lines()[$key]), 400);
        $this->resetErrorBag("line.{$key}");

        return $this->store($key, null);
    }

    /** Puts "Refer back to Dr. …" back in a management plan that was edited without it. */
    public function addReferral(): array
    {
        $line = $this->written->referral();
        abort_unless($line !== null, 404);

        $plan = trim($this->written->lines()['plan']['text']);

        return $this->written->mentionsReferral($plan) ? $this->texts() : $this->store('plan', trim("{$line}\n{$plan}"));
    }

    /** Diagnosis or recommendations changed in the left panel. */
    #[On('session-saved')]
    public function refreshReport(): void
    {
        unset($this->session, $this->written);
        $this->dispatch('report-lines', lines: $this->texts());
    }

    private function store(string $key, ?string $text, ?array $checks = null): array
    {
        $this->session->update(['report_json' => $this->written->withText($key, $text, $checks)]);
        unset($this->session, $this->written);

        return $this->texts();
    }

    /** @return array<string, string> line key => text */
    private function texts(): array
    {
        return array_map(fn (array $line) => $line['text'], $this->written->lines());
    }
}; ?>

@php
    $sections = $this->written->sections();
    $referral = $this->written->referral();
    $headings = ['history' => 'History and complaint', 'tests_done' => 'Tests done'];
    $hints = [
        'history' => 'e.g. Reduced hearing in both ears for one year. No H/O ear discharge…',
        'otoscopy_right' => 'e.g. Clear canal, intact TM', 'otoscopy_left' => 'e.g. Clear canal, intact TM',
        'plan' => 'One item per line',
    ];
    $earTone = ['Right' => 'text-danger', 'Left' => 'text-primary'];
@endphp

<div class="card mb-0 oto-report-form" x-data="reportForm" x-on:report-lines.window="apply($event.detail.lines)">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
            <h5 class="card-title mb-1">Report</h5>
            <p class="text-muted fs-12 mb-0">Page 1 of the printed report, in print order. Results are written for you; change any wording you like.</p>
        </div>
        <span class="oto-save-status" data-save-status wire:ignore></span>
        <a class="btn btn-sm btn-primary" target="_blank" rel="noopener" x-on:click="preview($event)" href="{{ route('lab.reports.preview', [$sessionId, 'template' => \App\Reports\ClinicalReport::KEY]) }}">
            <i class="ri-eye-line me-1"></i>Print preview
        </a>
    </div>
    <div class="card-body">
        @foreach ($sections as $section)
            <div class="mb-4" wire:key="rs-{{ $section['key'] }}">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h6 class="fw-semibold mb-0">{{ $headings[$section['key']] ?? $section['title'] }}</h6>
                    @if ($section['key'] === 'plan' && $referral && ! $this->written->mentionsReferral($section['lines'][0]['text']))
                        <button type="button" class="btn btn-sm btn-light py-0" x-on:click="addReferral()"><i class="ri-add-line me-1"></i>{{ $referral }}</button>
                    @endif
                </div>

                @isset($section['fork'])
                    <p class="mb-1 fs-13">
                        @foreach ($section['fork']['ears'] as $test => $ears)
                            <span class="me-3" wire:key="rf-{{ $test }}"><strong>{{ $test }}:</strong> {{ collect($ears)->map(fn ($v, $ear) => "{$ear} {$v}")->implode(' · ') }}</span>
                        @endforeach
                        @if ($section['fork']['weber'])<span><strong>Weber:</strong> {{ $section['fork']['weber'] }}</span>@endif
                    </p>
                    <p class="fs-12 text-muted mb-0">Printed as entered on the Tuning fork tab.</p>
                @endisset

                @if ($section['readonly'] ?? false)
                    <p class="mb-1 fs-13" style="white-space: pre-line">{{ $section['lines'][0]['text'] }}</p>
                    <p class="fs-12 text-muted mb-0">From "Comments &amp; findings" in the panel on the left.</p>
                @else
                    @if ($section['key'] === 'history')
                        @include('livewire.suite.partials.history-checks')
                    @endif
                    <div class="row g-3">
                        @foreach ($section['lines'] as $line)
                            @php($path = 'line.'.$line['key'])
                            <div @class(['col-lg-6' => $line['label'] !== '', 'col-12' => $line['label'] === '']) wire:key="rl-{{ $line['key'] }}">
                                <label @class(['form-label fs-13 mb-1', $earTone[$line['label']] ?? '', 'visually-hidden' => $line['label'] === '']) for="r-{{ $line['key'] }}">{{ $line['label'] !== '' ? $line['label'] : ($headings[$section['key']] ?? $section['title']) }}</label>
                                <div wire:ignore>
                                    <textarea id="r-{{ $line['key'] }}" data-line="{{ $line['key'] }}" class="form-control" rows="{{ ['history' => 4, 'plan' => 3][$line['key']] ?? 2 }}"
                                              maxlength="{{ WrittenReport::MAX_LENGTH }}" placeholder="{{ $hints[$line['key']] ?? '' }}"
                                              x-on:blur="save($el)" @if ($line['key'] === 'history') x-on:input="$dispatch('history-text', $el.value)" x-on:oto:text="$dispatch('history-text', $el.value)" @endif>{{ $line['text'] }}</textarea>
                                </div>
                                @if ($line['values'])
                                    <div class="fs-12 text-muted mt-1">{{ $line['values'] }}</div>
                                @endif
                                @error($path) <div class="invalid-feedback d-block" role="alert">{{ $message }}</div> @enderror
                                @if ($line['review'])
                                    <div class="alert alert-warning py-2 px-3 mt-2 mb-0 fs-13" role="status">
                                        <strong>Needs your review.</strong> {{ $line['review'] }} This note isn't printed.
                                    </div>
                                @endif
                                @if ($line['stale'])
                                    <div class="alert alert-warning py-2 px-3 mt-2 mb-0 fs-13" role="status">
                                        The suggested text changed after you edited this. It is now: "{{ $line['auto'] }}"
                                        <button type="button" class="btn btn-sm btn-link p-0 align-baseline" x-on:click="useAutomatic('{{ $line['key'] }}')">Use this</button>
                                    </div>
                                @elseif ($line['edited'] && $line['auto'] !== '')
                                    <div class="fs-12 text-muted mt-1">Edited.
                                        <button type="button" class="btn btn-sm btn-link p-0 align-baseline fs-12" x-on:click="useAutomatic('{{ $line['key'] }}')">Back to automatic text</button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
