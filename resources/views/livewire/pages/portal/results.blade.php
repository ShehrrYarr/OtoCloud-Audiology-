<?php

use App\Audiology\HearingLossGrade;
use App\Enums\HearingScale;
use App\Charts\AudiogramChart;
use App\Charts\TympanogramChart;
use App\Diagnostics\Calculations;
use App\Diagnostics\Catalog;
use App\Enums\Ear;
use App\Models\AudiologySession;
use App\Portal\PortalAccess;
use App\Reports\ReportContext;
use App\Reports\WrittenReport;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/* Read-only results viewer for the signed-in patient. */
new #[Layout('layouts.app')] #[Title('My results')] class extends Component {
    public ?int $sessionId = null;

    /** Counselling overlays the patient switched on. */
    #[Url(as: 'show')]
    public array $overlays = [];

    public function mount(?AudiologySession $session = null): void
    {
        $this->sessionId = $session?->exists ? PortalAccess::session($session)->id : PortalAccess::sessions()->value('id');
    }

    public function updatedOverlays(): void
    {
        $this->overlays = array_values(array_intersect($this->overlays, ['banana', 'sounds', 'severity']));
    }

    #[Computed]
    public function sessions()
    {
        return PortalAccess::sessions()->get();
    }

    #[Computed]
    public function session(): ?AudiologySession
    {
        return $this->sessionId
            ? PortalAccess::sessions()->whereKey($this->sessionId)->with('audiogramPoints', 'tympanometryRecords', 'acousticReflexes', 'modules', 'deviceTests')->first()
            : null;
    }

    /** PTA per ear for every session, oldest first. */
    #[Computed]
    public function trend(): array
    {
        return PortalAccess::sessions()->with('audiogramPoints')->get()->reverse()->map(fn ($s) => [
            'id' => $s->id,
            'date' => $s->session_datetime->format('d M Y'),
            'right' => HearingLossGrade::forEar($s->audiogramPoints, Ear::Right, HearingScale::forLab(auth()->user()->lab)),
            'left' => HearingLossGrade::forEar($s->audiogramPoints, Ear::Left, HearingScale::forLab(auth()->user()->lab)),
        ])->filter(fn ($row) => $row['right']['pta'] !== null || $row['left']['pta'] !== null)->values()->all();
    }
}; ?>

@php
    $s = $this->session;
    $points = $s?->audiogramPoints ?? collect();
    $hf = $points->contains(fn ($p) => $p->frequency_hz > 8000);
    $tymps = ($s?->tympanometryRecords ?? collect())->where('probe_hz', 226)->keyBy('ear');
    // The same sentences as on the patient's printed report, including the audiologist's own wording.
    $written = $tymps->isNotEmpty() ? (new WrittenReport(ReportContext::forSession($s)))->lines() : [];
    $scale = HearingScale::forLab(auth()->user()->lab);
@endphp

<div>
    <x-page-header title="My results" subtitle="Your hearing tests, as recorded by your audiologist." />

    @if (! $s)
        <div class="card"><div class="card-body text-center text-muted py-10">No test results yet. They appear here once your audiologist signs them off.</div></div>
    @else
        <div class="row g-4">
            <div class="col-xl-3">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0">Tests</h5></div>
                    <div class="list-group list-group-flush">
                        @foreach ($this->sessions as $row)
                            <a href="{{ route('portal.results', $row) }}" wire:navigate wire:key="res-{{ $row->id }}"
                               @class(['list-group-item list-group-item-action', 'active' => $row->id === $s->id]) @if ($row->id === $s->id) aria-current="true" @endif>
                                <div class="fw-medium">{{ $row->session_datetime->format('d M Y') }}</div>
                                <div class="fs-12 {{ $row->id === $s->id ? '' : 'text-muted' }}">{{ $row->protocol_name }}</div>
                            </a>
                        @endforeach
                    </div>
                </div>

                @if (count($this->trend) > 1)
                    <div class="card mb-0">
                        <div class="card-header"><h5 class="card-title mb-0">Over time</h5></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 fs-13">
                                <thead><tr><th>Date</th><th class="text-end text-danger">Right</th><th class="text-end text-primary">Left</th></tr></thead>
                                <tbody>
                                    @foreach ($this->trend as $t)
                                        <tr wire:key="trend-{{ $t['id'] }}" @class(['fw-semibold' => $t['id'] === $s->id])>
                                            <td>{{ $t['date'] }}</td>
                                            <td class="text-end">{{ $t['right']['pta'] ?? '—' }}</td>
                                            <td class="text-end">{{ $t['left']['pta'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer fs-12 text-muted">Average hearing level in dB HL. Lower is better.</div>
                    </div>
                @endif
            </div>

            <div class="col-xl-9">
                <div class="card mb-4">
                    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                        <div class="flex-grow-1">
                            <h5 class="card-title mb-0">Hearing test · {{ $s->session_datetime->format('d M Y') }}</h5>
                            <span class="fs-13 text-muted">{{ $s->protocol_name }}{{ $s->examiner_name ? ' · Examiner '.$s->examiner_name : '' }}</span>
                        </div>
                        <a href="{{ route('portal.reports.preview', $s) }}" target="_blank" class="btn btn-light btn-sm"><i class="ri-printer-line me-1"></i>Print</a>
                        <a data-download href="{{ route('portal.reports.pdf', $s) }}" class="btn btn-primary btn-sm"><i class="ri-download-2-line me-1"></i>PDF</a>
                    </div>
                    <div class="card-body">
                        @if ($points->isNotEmpty())
                            <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
                                <span class="fs-13 text-muted">Show on the chart:</span>
                                @foreach (['banana' => 'Speech sounds area', 'sounds' => 'Everyday sounds', 'severity' => 'Hearing loss levels'] as $key => $label)
                                    <div class="form-check form-switch mb-0" wire:key="ov-{{ $key }}">
                                        <input class="form-check-input" type="checkbox" id="ov-{{ $key }}" value="{{ $key }}" wire:model.live="overlays">
                                        <label class="form-check-label fs-13" for="ov-{{ $key }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="row g-4 mb-2">
                                @foreach (['right' => ['Right ear', 'text-danger'], 'left' => ['Left ear', 'text-primary']] as $ear => [$label, $cls])
                                    @php
                                        $pta = HearingLossGrade::forEar($points, $ear === 'right' ? Ear::Right : Ear::Left, $scale);
                                    @endphp
                                    <div class="col-lg-6" wire:key="aud-{{ $ear }}-{{ implode('-', $overlays) }}">
                                        <h6 class="text-center fw-semibold {{ $cls }} mb-2">{{ $label }}</h6>
                                        <div class="oto-portal-chart">
                                            {!! (new AudiogramChart($ear, $points, ['hf' => $hf, 'overlays' => $overlays, 'scale' => $scale, 'id' => 'p'.$ear.$s->id]))->render() !!}
                                        </div>
                                        <div class="text-center mt-2">
                                            @if ($pta['pta'] !== null)
                                                <span class="fw-semibold">{{ $pta['pta'] }} dB HL</span>
                                                <span class="badge bg-{{ $pta['tone'] === 'orange' ? 'warning' : $pta['tone'] }}-subtle text-{{ $pta['tone'] === 'orange' ? 'warning' : $pta['tone'] }} ms-1">{{ $pta['label'] }}</span>
                                                <div class="fs-13 text-muted mt-1">{{ PortalAccess::gradeHelp($pta['help']) }}</div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <x-audiogram-legend class="mt-3" />
                            <details class="mt-3 fs-13 text-muted">
                                <summary class="text-body">How to read an audiogram</summary>
                                <p class="mt-2 mb-1">Each mark is the quietest sound you could hear at that pitch. Pitch goes from low (left) to high (right); loudness goes from quiet (top) to loud (bottom).</p>
                                <p class="mb-0">Marks near the top mean better hearing. The average uses {{ $scale->rangeLabel(true) }}{{ $scale->usesRange() ? '. The degree, such as "Mild to moderate", goes from your best to your weakest mark in that range.' : ' and is graded with the '.$scale->fullName().' scale.' }}</p>
                            </details>
                        @else
                            <p class="text-muted mb-0">No audiogram was recorded in this test.</p>
                        @endif
                    </div>
                </div>

                @if ($tymps->isNotEmpty())
                    <div class="card mb-4">
                        <div class="card-header"><h5 class="card-title mb-0">Middle ear (tympanometry)</h5></div>
                        <div class="card-body">
                            <div class="row g-4">
                                @foreach (['right' => ['Right ear', 'text-danger'], 'left' => ['Left ear', 'text-primary']] as $ear => [$label, $cls])
                                    @php
                                        $rec = $tymps->get($ear);
                                    @endphp
                                    <div class="col-lg-6" wire:key="tymp-{{ $ear }}">
                                        <h6 class="text-center fw-semibold {{ $cls }} mb-2">{{ $label }}</h6>
                                        @if ($rec)
                                            <div class="oto-portal-chart">{!! (new TympanogramChart($ear, $rec, ['age' => $s->patientAge(), 'id' => 'pt'.$ear.$s->id]))->render() !!}</div>
                                            <div class="text-center mt-2">
                                                @if ($type = $rec->type($s->patientAge()))
                                                    <span class="badge bg-secondary-subtle text-secondary">Type {{ $type }}</span>
                                                    <div class="fs-13 text-muted mt-1">{{ $written["imp_{$ear}"]['text'] ?? '' }}</div>
                                                @endif
                                            </div>
                                        @else
                                            <p class="text-muted text-center">Not tested.</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                @php
                    $device = \App\DeviceTests\DeviceResults::forSession($s);
                    $curves = array_filter([
                        'ABR' => array_map(fn ($reading) => $reading->shown() === [] ? null : [$reading->result(), new \App\Charts\AbrChart($reading, ['height' => 400])], $device->abr()),
                        'OAE' => array_map(fn ($test) => [$test->result(), new \App\Charts\TeoaeChart($test)], $device->printedByEar('oae')),
                    ]);
                @endphp
                @foreach ($curves as $name => $ears)
                    <div class="card mb-4" wire:key="curves-{{ $name }}">
                        <div class="card-header"><h5 class="card-title mb-0">{{ $name === 'ABR' ? 'Brainstem response (ABR)' : 'Otoacoustic emissions (OAE)' }}</h5></div>
                        <div class="card-body">
                            <div class="row g-4">
                                @foreach (array_filter($ears) as $ear => [$result, $chart])
                                    <div class="col-md-6" wire:key="curve-{{ $name }}-{{ $ear }}">
                                        <div class="fw-semibold mb-2 {{ $ear === 'right' ? 'text-danger' : 'text-primary' }}">{{ ucfirst($ear) }} ear{{ $result ? ': '.\App\Models\DeviceTest::RESULTS[$result] : '' }}</div>
                                        <div class="oto-chart-frame">{!! $chart->render() !!}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="card-footer fs-12 text-muted">Full details are in your printed report.</div>
                    </div>
                @endforeach

                @if ($s->modules->isNotEmpty())
                    <div class="card mb-4">
                        <div class="card-header"><h5 class="card-title mb-0">Other tests</h5></div>
                        <ul class="list-group list-group-flush">
                            @foreach ($s->modules->filter(fn ($m) => Catalog::exists($m->module_key)) as $module)
                                @php
                                    $summary = Calculations::summary($module->module_key, $module->payload_json ?? []);
                                @endphp
                                <li class="list-group-item" wire:key="mod-{{ $module->id }}">
                                    <div class="fw-medium">{{ Catalog::get($module->module_key)['label'] }}</div>
                                    @foreach ($summary as [$k, $v])
                                        <div class="fs-13 text-muted">{{ $k }}: {{ $v }}</div>
                                    @endforeach
                                    @if (! empty($module->payload_json['findings'] ?? null))
                                        <div class="fs-13 mt-1">{{ $module->payload_json['findings'] }}</div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="card-footer fs-12 text-muted">Full details are in your printed report.</div>
                    </div>
                @endif

                @if ($s->diagnosis || $s->recommendations)
                    <div class="card mb-0">
                        <div class="card-header"><h5 class="card-title mb-0">Notes from your audiologist</h5></div>
                        <div class="card-body">
                            @if ($s->diagnosis)
                                <h6 class="fw-semibold">Findings</h6>
                                <p @class(['mb-0' => ! $s->recommendations])>{!! nl2br(e($s->diagnosis)) !!}</p>
                            @endif
                            @if ($s->recommendations)
                                <h6 class="fw-semibold">Recommendations</h6>
                                <p class="mb-0">{!! nl2br(e($s->recommendations)) !!}</p>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
