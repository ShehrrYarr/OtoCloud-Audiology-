<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AudiologySession;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\TympanometryRecord;
use App\Support\ClinicClock;
use App\Support\PatientVisits;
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
            'upcoming' => Appointment::where('scheduled_at', '>=', ClinicClock::now())
                ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])->count(),
        ];
    }

    /** Patients seen in each of the last 12 months, newest first. */
    #[Computed]
    public function months(): array
    {
        return PatientVisits::months();
    }

    #[Computed]
    public function recentPatients()
    {
        return Patient::latest()->limit(6)->get();
    }

    /** Doctors who referred the most clients in the last 90 days. */
    #[Computed]
    public function topReferrers()
    {
        return Doctor::query()
            ->withCount(['patients as recent_referrals' => fn ($q) => $q->where('referred_at', '>=', now()->subDays(90))])
            ->orderByDesc('recent_referrals')
            ->orderBy('search_key')
            ->limit(5)
            ->get()
            ->filter(fn (Doctor $doctor) => $doctor->recent_referrals > 0)
            ->values();
    }

    #[Computed]
    public function upcomingAppointments()
    {
        return Appointment::with('patient')
            ->where('scheduled_at', '>=', ClinicClock::now()->startOfDay())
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

    @php $most = max(1, ...array_column($this->months, 'seen')); @endphp
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <div class="flex-grow-1">
                <h5 class="card-title mb-0">Patients per month</h5>
                <p class="text-muted fs-13 mb-0">Everyone who came for a test, each person counted once a month. Click a month to see who.</p>
            </div>
            <a href="{{ route('lab.patient-list') }}" wire:navigate class="fs-13">Patient list</a>
        </div>
        <ul class="list-unstyled mb-0 py-2 oto-months">
            @foreach ($this->months as $month)
                <li wire:key="month-{{ $month['from'] }}">
                    <a href="{{ route('lab.patient-list', ['from' => $month['from'], 'to' => $month['to']]) }}" wire:navigate class="oto-month"
                       aria-label="{{ $month['label'] }}: {{ $month['seen'] }} {{ Str::plural('patient', $month['seen']) }}, {{ $month['new'] }} new">
                        <span class="oto-month-name">{{ $month['label'] }}</span>
                        <span class="oto-month-track"><span class="oto-month-bar" style="width: {{ round($month['seen'] / $most * 100, 1) }}%"></span></span>
                        <span class="oto-month-total">{{ $month['seen'] }}</span>
                        <span class="oto-month-new">{{ $month['new'] }} new</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="row g-4">
        <div class="col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Recently added clients</h5></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-body-tertiary">
                            <tr><th>Person ID</th><th>Name</th><th>Mobile</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($this->recentPatients as $patient)
                                <tr wire:key="recent-patient-{{ $patient->id }}">
                                    <td class="fw-medium">{{ $patient->person_id }}</td>
                                    <td>{{ $patient->full_name }}</td>
                                    <td>{{ $patient->mobile_display ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-5">No clients yet.</td></tr>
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
    <div class="row g-4 mt-0">
        <div class="col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header d-flex align-items-center">
                    <h5 class="card-title mb-0 flex-grow-1">Top referring doctors <span class="fs-13 fw-normal text-muted">· last 90 days</span></h5>
                    <a href="{{ route('lab.doctors') }}" wire:navigate class="fs-13">All doctors</a>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->topReferrers as $doctor)
                        <li class="list-group-item d-flex align-items-center gap-3" wire:key="top-referrer-{{ $doctor->id }}">
                            <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis flex-shrink-0" aria-hidden="true">{{ $loop->iteration }}</span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-medium text-truncate">{{ $doctor->name }}
                                    @if ($doctor->isArchived())<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Archived</span>@endif
                                </div>
                                @if ($doctor->details)<div class="fs-12 text-muted text-truncate">{{ $doctor->details }}</div>@endif
                            </div>
                            <a href="{{ route('lab.clients', ['doctor' => $doctor->id]) }}" wire:navigate class="text-nowrap fw-semibold">
                                {{ $doctor->recent_referrals }} {{ Str::plural('client', $doctor->recent_referrals) }}
                            </a>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-5">No referrals in the last 90 days. Choose a client's referring doctor on the client form.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
