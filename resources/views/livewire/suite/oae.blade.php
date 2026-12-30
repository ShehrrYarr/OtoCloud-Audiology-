<?php

use App\Charts\TeoaeChart;
use App\DeviceTests\DeviceResults;
use App\DeviceTests\DeviceTestReview;
use App\Models\AudiologySession;
use App\Models\DeviceTest;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/* TEOAE from the Sentiero, both ears side by side. */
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

    public function result(int $test, string $result, DeviceTestReview $review): void
    {
        abort_unless(isset(DeviceTest::RESULTS[$result]), 400);
        $found = $this->results->tests('oae', 'right')->concat($this->results->tests('oae', 'left'))->firstWhere('id', $test) ?? abort(404);
        $review->set($found, 'result', $result);
    }

    public function choose(string $ear, string $test, DeviceTestReview $review): void
    {
        abort_unless(in_array($ear, ['right', 'left'], true), 400);
        $review->choose($this->results, 'oae', $ear, $test === '' ? null : ($this->results->tests('oae', $ear)->firstWhere('id', (int) $test) ?? abort(404)));
    }

    public function rendering(): void
    {
        unset($this->results);
    }
}; ?>

@php
    $results = $this->results;
@endphp

<div class="card mb-0">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
            <h5 class="card-title mb-1">TEOAE from the Sentiero</h5>
            <p class="text-muted fs-12 mb-0">A Pass is filled in for you. For any other result, choose it before you print.</p>
        </div>
        <span class="oto-save-status" data-save-status wire:ignore></span>
    </div>
    <div class="card-body">
        <div class="row g-4">
            @foreach (['right' => 'Right', 'left' => 'Left'] as $ear => $earLabel)
                @php
                    $tests = $results->tests('oae', $ear);
                    $test = $results->printed('oae', $ear);
                @endphp
                <div class="col-xl-6" wire:key="oae-{{ $ear }}">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h6 @class(['fw-semibold mb-0', 'text-danger' => $ear === 'right', 'text-primary' => $ear === 'left'])>{{ $earLabel }}</h6>
                        @if ($tests->isNotEmpty())
                            <x-device-test-picker :tests="$tests" :printed="$test" :ear="$ear" />
                        @endif
                    </div>
                    @if (! $test)
                        <div class="oto-abr-empty text-muted fs-13">{{ $tests->isEmpty() ? 'No TEOAE for this ear in this session.' : 'Nothing is printed for this ear. Choose a test above to see it.' }}</div>
                    @else
                        <div wire:key="oae-test-{{ $test->id }}">
                            <x-device-test-result :test="$test" what="TEOAE" />
                            <div class="oto-chart-frame">{!! (new TeoaeChart($test))->render() !!}</div>
                            <div class="d-flex gap-4 fs-13 mt-2">
                                <span><span class="text-muted">Artefact</span> {{ $test->payload_json['teoae']['artefact'] }} %</span>
                                <span><span class="text-muted">Stability</span> {{ $test->payload_json['teoae']['stability'] }} %</span>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
