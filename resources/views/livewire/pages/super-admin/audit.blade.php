<?php

use App\Models\AuditLog;
use App\Models\Lab;
use App\Support\ClinicClock;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/* Super Admin: platform-wide audit trail (append-only). */
new #[Layout('layouts.app')] #[Title('Audit log')] class extends Component {
    use WithPagination;

    protected string $paginationTheme = 'bootstrap';

    #[Url(as: 'lab')]
    public string $labId = '';

    #[Url]
    public string $action = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'support')]
    public bool $supportOnly = false;

    public function updating($property): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function labs()
    {
        return Lab::orderBy('name')->get(['id', 'name', 'code']);
    }

    #[Computed]
    public function actions()
    {
        return AuditLog::query()->distinct()->orderBy('action')->pluck('action');
    }

    #[Computed]
    public function logs()
    {
        $term = trim($this->search);

        return AuditLog::query()
            ->with(['lab:id,name,code', 'user:id,name,email,role', 'impersonator:id,name'])
            ->when($this->labId === 'platform', fn ($q) => $q->whereNull('lab_id'))
            ->when(ctype_digit($this->labId), fn ($q) => $q->where('lab_id', (int) $this->labId))
            ->when($this->action !== '', fn ($q) => $q->where('action', $this->action))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('description', 'like', "%{$term}%")
                ->orWhere('ip_address', 'like', "%{$term}%")
                ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))))
            ->when(\App\Support\PatientVisits::day($this->from), fn ($q, $day) => $q->where('created_at', '>=', ClinicClock::startOf($day)))
            ->when(\App\Support\PatientVisits::day($this->to), fn ($q, $day) => $q->where('created_at', '<', ClinicClock::startOf($day)->addDay()))
            ->when($this->supportOnly, fn ($q) => $q->whereNotNull('impersonator_id'))
            ->latest('created_at')->latest('id') // both, to use the (lab_id|action, created_at) indexes
            ->paginate(25);
    }

    public function clearFilters(): void
    {
        $this->reset('labId', 'action', 'search', 'from', 'to', 'supportOnly');
        $this->resetPage();
    }
}; ?>

<div>
    <x-page-header title="Audit log" subtitle="Sign-ins, changes and support access across every lab. Entries can't be edited or deleted." />

    <div class="card mb-0">
        <div class="card-header d-flex flex-wrap gap-2 align-items-center">
            <div class="form-icon" style="min-width: 16rem">
                <input type="search" wire:model.live.debounce.300ms="search" class="form-control form-control-icon" placeholder="Search text, user or IP…" aria-label="Search">
                <i class="ri-search-2-line text-muted"></i>
            </div>
            <select wire:model.live="labId" class="form-select w-auto" aria-label="Lab">
                <option value="">All labs</option>
                <option value="platform">Platform (no lab)</option>
                @foreach ($this->labs as $l)
                    <option value="{{ $l->id }}" wire:key="al-{{ $l->id }}">{{ $l->name }} ({{ $l->code }})</option>
                @endforeach
            </select>
            <select wire:model.live="action" class="form-select w-auto" aria-label="Action">
                <option value="">All actions</option>
                @foreach ($this->actions as $a)
                    <option value="{{ $a }}" wire:key="aa-{{ $a }}">{{ $a }}</option>
                @endforeach
            </select>
            <input type="date" wire:model.live="from" class="form-control w-auto" aria-label="From">
            <input type="date" wire:model.live="to" class="form-control w-auto" aria-label="To">
            <div class="form-check form-switch ms-1">
                <input class="form-check-input" type="checkbox" id="support-only" wire:model.live="supportOnly">
                <label class="form-check-label" for="support-only">Support access only</label>
            </div>
            <button type="button" class="btn btn-light ms-auto" wire:click="clearFilters">Clear</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-body-tertiary">
                    <tr><th scope="col">When</th><th scope="col">Lab</th><th scope="col">User</th><th scope="col">Action</th><th scope="col">Details</th><th scope="col">IP</th></tr>
                </thead>
                <tbody>
                    @forelse ($this->logs as $log)
                        <tr wire:key="log-{{ $log->id }}">
                            <td class="text-nowrap fs-13" title="{{ ClinicClock::show($log->created_at)->toIso8601String() }}">{{ ClinicClock::show($log->created_at)->format('d M Y H:i:s') }}</td>
                            <td class="fs-13">{{ $log->lab ? $log->lab->code : '—' }}</td>
                            <td class="fs-13">
                                {{ $log->user?->name ?? 'System' }}
                                @if ($log->user) <div class="text-muted fs-12">{{ $log->user->role->label() }}</div> @endif
                            </td>
                            <td><code class="fs-12">{{ $log->action }}</code></td>
                            <td class="fs-13 oto-cell-wrap">
                                {{ $log->description }}
                                @if ($log->impersonator)
                                    <span class="badge bg-info-subtle text-info ms-1">by {{ $log->impersonator->name }} (support)</span>
                                @endif
                            </td>
                            <td class="text-muted fs-12 text-nowrap">{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">No entries match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->logs->hasPages())
            <div class="card-footer">{{ $this->logs->links() }}</div>
        @endif
    </div>
</div>
