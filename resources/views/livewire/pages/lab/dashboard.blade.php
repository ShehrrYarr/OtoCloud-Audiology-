<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Models\TympanometryRecord;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function stats(): array
    {
        return [
            'patients' => Patient::count(),
            'sessions' => AudiologySession::count(),
            'tymps' => TympanometryRecord::count(),
            'upcoming' => Appointment::where('scheduled_at', '>=', now())
                ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])->count(),
        ];
    }

    #[Computed]
    public function recentPatients()
    {
        return Patient::latest()->limit(6)->get();
    }

    #[Computed]
    public function upcomingAppointments()
    {
        return Appointment::with('patient')
            ->where('scheduled_at', '>=', now()->startOfDay())
            ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])
            ->orderBy('scheduled_at')
            ->limit(6)
            ->get();
    }
}; ?>

<div>
    <x-page-header title="Dashboard" :subtitle="'Welcome back, '.auth()->user()->name" />

    <div class="row g-4 mb-5">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Clients" :value="$this->stats['patients']" icon="ri-contacts-book-2-line" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Audiology sessions" :value="$this->stats['sessions']" icon="ri-line-chart-line" tone="danger" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Tympanograms" :value="$this->stats['tymps']" icon="ri-pulse-line" tone="info" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Upcoming appointments" :value="$this->stats['upcoming']" icon="ri-calendar-schedule-line" tone="success" /></div>
    </div>

    <div class="row g-4">
        <div class="col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Recently added clients</h5></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-body-tertiary">
                            <tr><th>Person ID</th><th>Name</th><th>Mobile</th><th>City</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($this->recentPatients as $patient)
                                <tr wire:key="recent-patient-{{ $patient->id }}">
                                    <td class="fw-medium">{{ $patient->person_id }}</td>
                                    <td>{{ $patient->full_name }}</td>
                                    <td>{{ $patient->mobile_display ?? '—' }}</td>
                                    <td>{{ $patient->city ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-5">No clients yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Upcoming appointments</h5></div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->upcomingAppointments as $appointment)
                        <li class="list-group-item d-flex align-items-center gap-3" wire:key="upcoming-{{ $appointment->id }}">
                            <div class="text-center flex-shrink-0" style="width: 3.25rem">
                                <div class="fs-12 text-muted text-uppercase">{{ $appointment->scheduled_at->format('M') }}</div>
                                <div class="fs-4 fw-semibold lh-1">{{ $appointment->scheduled_at->format('d') }}</div>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-medium text-truncate">{{ $appointment->patient->full_name }}</div>
                                <div class="fs-12 text-muted">{{ $appointment->service_type->label() }} · {{ $appointment->scheduled_at->format('g:i A') }}</div>
                            </div>
                            <span class="badge bg-{{ $appointment->status->badge() }}-subtle text-{{ $appointment->status->badge() }}">{{ $appointment->status->label() }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-5">Nothing scheduled.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
