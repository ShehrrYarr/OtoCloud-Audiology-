<?php

use App\Models\AudiologySession;
use App\Models\AuditLog;
use App\Models\Lab;
use App\Models\Patient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('Platform dashboard')] class extends Component {
    #[Computed]
    public function stats(): array
    {
        return [
            'labs' => Lab::count(),
            'active' => Lab::active()->count(),
            'patients' => Patient::count(),
            'sessions' => AudiologySession::count(),
        ];
    }

    #[Computed]
    public function labs()
    {
        return Lab::with('admin', 'plan')
            ->withCount(['patients', 'audiologySessions'])
            ->orderBy('name')
            ->get();
    }

    /** Labs whose subscription ends within 30 days or has ended. */
    #[Computed]
    public function expiring()
    {
        return Lab::whereNotNull('subscription_ends_at')->whereDate('subscription_ends_at', '<=', today()->addDays(30))->orderBy('subscription_ends_at')->get();
    }

    #[Computed]
    public function activity()
    {
        return AuditLog::with('user', 'lab')->latest('created_at')->limit(8)->get();
    }
}; ?>

<div>
    <x-page-header title="Platform dashboard" subtitle="Usage across every lab on OtoCloud." />

    <div class="row g-4 mb-5">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Total labs" :value="$this->stats['labs']" icon="ri-building-2-line" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Active labs" :value="$this->stats['active']" icon="ri-checkbox-circle-line" tone="success" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Total patients" :value="$this->stats['patients']" icon="ri-contacts-book-2-line" tone="info" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Total sessions" :value="$this->stats['sessions']" icon="ri-line-chart-line" tone="danger" /></div>
    </div>

    @if ($this->expiring->isNotEmpty())
        <div class="alert alert-warning d-flex flex-wrap gap-2 align-items-center">
            <i class="ri-time-line fs-5"></i>
            <span class="fw-medium">Subscriptions to renew:</span>
            @foreach ($this->expiring as $exp)
                <a href="{{ route('ops.labs.show', $exp) }}" wire:navigate wire:key="exp-{{ $exp->id }}" class="badge {{ $exp->subscription_ends_at->endOfDay()->isPast() ? 'bg-danger' : 'bg-warning text-dark' }}">
                    {{ $exp->code }} · {{ $exp->subscription_ends_at->endOfDay()->isPast() ? 'ended' : 'ends' }} {{ $exp->subscription_ends_at->format('d M') }}
                </a>
            @endforeach
        </div>
    @endif

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card h-100 mb-0">
                <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Labs</h5><a href="{{ route('ops.labs') }}" wire:navigate class="btn btn-sm btn-light">Manage labs</a></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-body-tertiary">
                            <tr><th>Lab</th><th>Lab admin</th><th>Plan</th><th class="text-end">Patients</th><th class="text-end">Sessions</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($this->labs as $lab)
                                <tr wire:key="ops-lab-{{ $lab->id }}">
                                    <td>
                                        <a href="{{ route('ops.labs.show', $lab) }}" wire:navigate class="fw-medium text-reset">{{ $lab->name }}</a>
                                        <div class="fs-12 text-muted">{{ $lab->code }} · {{ $lab->city }}</div>
                                    </td>
                                    <td>{{ $lab->admin?->email ?? '—' }}</td>
                                    <td>{{ $lab->plan?->name ?? '—' }}</td>
                                    <td class="text-end">{{ $lab->patients_count }}</td>
                                    <td class="text-end">{{ $lab->audiology_sessions_count }}</td>
                                    <td>
                                        @if ($lab->is_active)
                                            <span class="badge bg-success-subtle text-success">Active</span>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger">Suspended</span>
                                        @endif
                                        @if ($lab->is_demo)
                                            <span class="badge bg-warning-subtle text-warning">Demo</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100 mb-0">
                <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Recent activity</h5><a href="{{ route('ops.audit') }}" wire:navigate class="btn btn-sm btn-light">Audit log</a></div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->activity as $entry)
                        <li class="list-group-item" wire:key="activity-{{ $entry->id }}">
                            <div class="fw-medium">{{ $entry->description ?? $entry->action }}</div>
                            <div class="fs-12 text-muted">{{ $entry->user?->name ?? 'System' }} · {{ $entry->lab?->code ?? 'Platform' }} · {{ $entry->created_at->diffForHumans() }}</div>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-5">No activity yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
