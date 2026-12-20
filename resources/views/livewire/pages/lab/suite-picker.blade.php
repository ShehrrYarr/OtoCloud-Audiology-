<?php

use App\Models\Patient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/* Sidebar entry for AUD / IMP: pick the client first, like opening the Diagnostic Suite from OtoAccess. */
new #[Layout('layouts.app')] class extends Component {
    #[Locked]
    public string $test = 'aud';

    public string $search = '';

    public function mount(): void
    {
        $this->test = match (true) {
            request()->routeIs('lab.tympanometry') => 'imp',
            request()->routeIs('lab.modules') => 'speech',
            default => 'aud',
        };
    }

    public function rendering($view): void
    {
        $view->title($this->heading());
    }

    public function heading(): string
    {
        return match ($this->test) {
            'aud' => 'Audiometry (AUD)',
            'imp' => 'Tympanometry (IMP)',
            default => 'Extended tests',
        };
    }

    #[Computed]
    public function patients()
    {
        $term = trim($this->search);

        return Patient::query()
            ->withMax('audiologySessions', 'session_datetime')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('person_id', 'like', "%{$term}%")))
            ->orderByDesc('with_schedule_today')
            ->orderByDesc('audiology_sessions_max_session_datetime')
            ->orderByDesc('id')
            ->limit(24)
            ->get();
    }
}; ?>

<div>
    <x-page-header :title="$this->heading()" subtitle="Choose a client to open the Diagnostic Suite." />

    <div class="card mb-0">
        <div class="card-header">
            <div class="form-icon" style="max-width: 420px">
                <input type="search" wire:model.live.debounce.250ms="search" class="form-control form-control-icon" placeholder="Search name or Person ID…" autofocus>
                <i class="ri-search-2-line text-muted"></i>
            </div>
        </div>
        <div class="list-group list-group-flush">
            @forelse ($this->patients as $patient)
                <a href="{{ route('lab.suite', ['patient' => $patient, 'test' => $test]) }}" wire:navigate wire:key="pick-{{ $patient->id }}"
                   class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                    <span class="avatar avatar-title rounded-circle bg-primary-subtle text-primary fw-semibold">{{ $patient->initials ?: mb_substr($patient->first_name, 0, 1) }}</span>
                    <span class="flex-grow-1">
                        <span class="d-block fw-medium">{{ $patient->full_name }}
                            @if ($patient->with_schedule_today)
                                <span class="badge bg-warning-subtle text-warning ms-1">Today</span>
                            @endif
                        </span>
                        <span class="d-block fs-12 text-muted">{{ $patient->person_id }} · {{ $patient->city ?? '—' }}</span>
                    </span>
                    <span class="fs-12 text-muted text-end">
                        @if ($patient->audiology_sessions_max_session_datetime)
                            Last session {{ \Illuminate\Support\Carbon::parse($patient->audiology_sessions_max_session_datetime)->format('d M Y') }}
                        @else
                            No sessions
                        @endif
                    </span>
                    <i class="ri-arrow-right-s-line text-muted"></i>
                </a>
            @empty
                <div class="list-group-item text-center text-muted py-5">No clients found.</div>
            @endforelse
        </div>
    </div>
</div>
