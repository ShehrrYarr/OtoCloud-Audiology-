<?php

use App\Audiology\HearingLossGrade;
use App\Enums\HearingScale;
use App\Enums\AppointmentStatus;
use App\Enums\Ear;
use App\Models\Patient;
use App\Portal\PortalAccess;
use App\Support\ClinicClock;
use App\Support\Identifiers;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('My hearing')] class extends Component {
    #[Computed]
    public function patient(): Patient
    {
        return PortalAccess::patient();
    }

    #[Computed]
    public function upcoming()
    {
        return $this->patient->appointments()
            ->where('scheduled_at', '>=', ClinicClock::now()->startOfDay())
            ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])
            ->orderBy('scheduled_at')
            ->limit(3)
            ->get();
    }

    #[Computed]
    public function sessions()
    {
        return PortalAccess::sessions($this->patient)->withCount('audiogramPoints', 'tympanometryRecords', 'modules', 'deviceTests')->get();
    }

    #[Computed]
    public function latest(): ?array
    {
        $session = $this->sessions->first();
        if (! $session) {
            return null;
        }
        $points = $session->audiogramPoints()->get();

        return [
            'session' => $session,
            'right' => HearingLossGrade::forEar($points, Ear::Right, HearingScale::forLab(auth()->user()->lab)),
            'left' => HearingLossGrade::forEar($points, Ear::Left, HearingScale::forLab(auth()->user()->lab)),
        ];
    }
}; ?>

@php($lab = auth()->user()->lab)

<div>
    <x-page-header :title="'Hello, '.$this->patient->first_name" :subtitle="'Your hearing records at '.$lab->name" />

    <div class="row g-4">
        <div class="col-xl-8">
            @if ($latest = $this->latest)
                <div class="card mb-4">
                    <div class="card-header d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h5 class="card-title mb-0">Latest hearing test</h5>
                            <span class="fs-13 text-muted">{{ $latest['session']->session_datetime->format('d M Y') }} · {{ $latest['session']->examiner_name ? 'Examiner '.$latest['session']->examiner_name : $latest['session']->protocol_name }}</span>
                        </div>
                        <a href="{{ route('portal.results', $latest['session']) }}" wire:navigate class="btn btn-primary btn-sm">View results</a>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            @foreach (['right' => ['Right ear', 'danger'], 'left' => ['Left ear', 'primary']] as $ear => [$label, $color])
                                @php($pta = $latest[$ear])
                                <div class="col-md-6" wire:key="latest-{{ $ear }}">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="badge bg-{{ $color }}-subtle text-{{ $color }} me-2">{{ $label }}</span>
                                            @if ($pta['grade'])
                                                <span class="badge bg-{{ $pta['tone'] === 'orange' ? 'warning' : $pta['tone'] }}">{{ $pta['grade'] }} ({{ $pta['scale'] }})</span>
                                            @endif
                                        </div>
                                        @if ($pta['pta'] !== null)
                                            <div class="fs-3 fw-semibold">{{ $pta['pta'] }} <span class="fs-6 text-muted fw-normal">dB HL average</span></div>
                                            <p class="text-muted fs-13 mb-0">{{ PortalAccess::gradeHelp($pta['grade']) }}</p>
                                        @else
                                            <p class="text-muted mb-0">No average for this ear in this test.</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @if ($latest['session']->recommendations)
                            <div class="alert alert-info mt-3 mb-0">
                                <div class="fw-medium mb-1"><i class="ri-lightbulb-line me-1"></i>Your audiologist recommends</div>
                                {!! nl2br(e($latest['session']->recommendations)) !!}
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card mb-0">
                <div class="card-header d-flex align-items-center">
                    <h5 class="card-title mb-0 flex-grow-1">Test history</h5>
                    @if ($this->sessions->isNotEmpty())
                        <a href="{{ route('portal.reports') }}" wire:navigate class="btn btn-light btn-sm"><i class="ri-file-pdf-2-line me-1"></i>Reports</a>
                    @endif
                </div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->sessions as $session)
                        <li class="list-group-item" wire:key="portal-session-{{ $session->id }}">
                            <a href="{{ route('portal.results', $session) }}" wire:navigate class="d-flex justify-content-between align-items-center text-reset">
                                <span>
                                    <span class="fw-medium">{{ $session->session_datetime->format('d M Y') }}</span>
                                    <span class="d-block fs-12 text-muted">{{ $session->protocol_name }}{{ $session->examiner_name ? ' · Examiner '.$session->examiner_name : '' }}</span>
                                </span>
                                <span class="d-flex gap-2 align-items-center">
                                    @if ($session->audiogram_points_count)<span class="badge bg-danger-subtle text-danger">Audiogram</span>@endif
                                    @if ($session->tympanometry_records_count)<span class="badge bg-info-subtle text-info">Tympanogram</span>@endif
                                    @if ($session->device_tests_count)<span class="badge bg-primary-subtle text-primary">ABR / OAE</span>@endif
                                    @if ($session->modules_count)<span class="badge bg-secondary-subtle text-secondary">+{{ $session->modules_count }} tests</span>@endif
                                    <i class="ri-arrow-right-s-line text-muted"></i>
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-5">No test results yet. They appear here once your audiologist signs them off.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card mb-4">
                <div class="card-header d-flex align-items-center">
                    <h5 class="card-title mb-0 flex-grow-1">Upcoming appointments</h5>
                    <a href="{{ route('portal.appointments') }}" wire:navigate class="fs-13">All</a>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->upcoming as $appointment)
                        <li class="list-group-item" wire:key="portal-apt-{{ $appointment->id }}">
                            <div class="d-flex justify-content-between align-items-start">
                                <span class="fw-medium">{{ $appointment->service_type->label() }}</span>
                                <span class="badge bg-{{ $appointment->status->badge() }}-subtle text-{{ $appointment->status->badge() }}">{{ $appointment->status->label() }}</span>
                            </div>
                            <span class="d-block fs-13 text-muted">{{ $appointment->scheduled_at->format('l, d M Y · g:i A') }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-4">No upcoming appointments.</li>
                    @endforelse
                </ul>
            </div>
            @if ($doctor = $this->patient->referringDoctor)
                <div class="card mb-4">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Referred by</h5>
                        <p class="fw-medium mb-1"><i class="ri-stethoscope-line me-1 text-muted" aria-hidden="true"></i>{{ $doctor->name }}</p>
                        @if ($doctor->details)<p class="text-muted mb-0">{{ $doctor->details }}</p>@endif
                    </div>
                </div>
            @endif
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title mb-3">My lab</h5>
                    <p class="fw-medium mb-1">{{ $lab->name }}</p>
                    @if ($lab->address || $lab->city)<p class="text-muted mb-1">{{ collect([$lab->address, $lab->city])->filter()->implode(', ') }}</p>@endif
                    @if ($lab->phone)<p class="mb-1"><i class="ri-phone-line me-1 text-muted"></i><a href="tel:{{ $lab->phone }}">{{ Identifiers::formatPhone($lab->phone) }}</a></p>@endif
                    @if ($lab->email)<p class="mb-0"><i class="ri-mail-line me-1 text-muted"></i><a href="mailto:{{ $lab->email }}">{{ $lab->email }}</a></p>@endif
                </div>
            </div>
            <div class="card mb-0">
                <div class="card-body">
                    <h5 class="card-title mb-3">My details</h5>
                    <dl class="row mb-0 fs-14">
                        <dt class="col-5 text-muted fw-normal">Person ID</dt><dd class="col-7">{{ $this->patient->person_id }}</dd>
                        <dt class="col-5 text-muted fw-normal">Birth date</dt><dd class="col-7">{{ $this->patient->birth_date->format('d M Y') }}</dd>
                        <dt class="col-5 text-muted fw-normal">Gender</dt><dd class="col-7">{{ $this->patient->gender->label() }}</dd>
                        <dt class="col-5 text-muted fw-normal">Mobile</dt><dd class="col-7">{{ $this->patient->mobile_display ?? '—' }}</dd>
                        <dt class="col-5 text-muted fw-normal">CNIC</dt><dd class="col-7 mb-0">{{ $this->patient->cnic_display ?? '—' }}</dd>
                    </dl>
                    <p class="fs-12 text-muted mt-3 mb-0">Details wrong? Please ask the lab to correct them.</p>
                </div>
            </div>
        </div>
    </div>
</div>
