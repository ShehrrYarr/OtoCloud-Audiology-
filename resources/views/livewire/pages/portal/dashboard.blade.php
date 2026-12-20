<?php

use App\Enums\AppointmentStatus;
use App\Models\Patient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('My hearing')] class extends Component {
    #[Computed]
    public function patient(): Patient
    {
        // A customer sees exactly one patient record: their own.
        return Patient::where('user_id', auth()->id())->firstOrFail();
    }

    #[Computed]
    public function upcoming()
    {
        return $this->patient->appointments()
            ->where('scheduled_at', '>=', now()->startOfDay())
            ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])
            ->orderBy('scheduled_at')
            ->get();
    }

    #[Computed]
    public function sessions()
    {
        return $this->patient->audiologySessions()->withCount('audiogramPoints', 'tympanometryRecords')->latest('session_datetime')->get();
    }
}; ?>

<div>
    <x-page-header :title="'Hello, '.$this->patient->first_name" :subtitle="auth()->user()->lab->name" />

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title mb-4">My details</h5>
                    <dl class="row mb-0 fs-14">
                        <dt class="col-5 text-muted fw-normal">Person ID</dt><dd class="col-7">{{ $this->patient->person_id }}</dd>
                        <dt class="col-5 text-muted fw-normal">Birth date</dt><dd class="col-7">{{ $this->patient->birth_date->format('d M Y') }}</dd>
                        <dt class="col-5 text-muted fw-normal">Gender</dt><dd class="col-7">{{ $this->patient->gender->label() }}</dd>
                        <dt class="col-5 text-muted fw-normal">Mobile</dt><dd class="col-7">{{ $this->patient->mobile_display ?? '—' }}</dd>
                        <dt class="col-5 text-muted fw-normal">CNIC</dt><dd class="col-7 mb-0">{{ $this->patient->cnic_display ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card mb-0">
                <div class="card-body">
                    <h5 class="card-title mb-3">My lab</h5>
                    <p class="fw-medium mb-1">{{ auth()->user()->lab->name }}</p>
                    <p class="text-muted mb-1">{{ auth()->user()->lab->address }}, {{ auth()->user()->lab->city }}</p>
                    <p class="text-muted mb-0">{{ \App\Support\Identifiers::formatPhone(auth()->user()->lab->phone) }}</p>
                </div>
            </div>
        </div>
        <div class="col-xl-8">
            <div class="card mb-4">
                <div class="card-header"><h5 class="card-title mb-0">Upcoming appointments</h5></div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->upcoming as $appointment)
                        <li class="list-group-item d-flex justify-content-between align-items-center" wire:key="portal-apt-{{ $appointment->id }}">
                            <span>
                                <span class="fw-medium">{{ $appointment->service_type->label() }}</span>
                                <span class="d-block fs-12 text-muted">{{ $appointment->scheduled_at->format('l, d M Y · g:i A') }}</span>
                            </span>
                            <span class="badge bg-{{ $appointment->status->badge() }}-subtle text-{{ $appointment->status->badge() }}">{{ $appointment->status->label() }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-5">No upcoming appointments.</li>
                    @endforelse
                </ul>
            </div>
            <div class="card mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Test history</h5></div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->sessions as $session)
                        <li class="list-group-item d-flex justify-content-between align-items-center" wire:key="portal-session-{{ $session->id }}">
                            <span>
                                <span class="fw-medium">{{ $session->protocol_name }}</span>
                                <span class="d-block fs-12 text-muted">{{ $session->session_datetime->format('d M Y') }} · Examiner {{ $session->examiner_name ?? '—' }}</span>
                            </span>
                            <span class="d-flex gap-2">
                                @if ($session->audiogram_points_count)
                                    <span class="badge bg-danger-subtle text-danger">Audiogram</span>
                                @endif
                                @if ($session->tympanometry_records_count)
                                    <span class="badge bg-info-subtle text-info">Tympanogram</span>
                                @endif
                            </span>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-5">No test results yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
