<?php

use App\Enums\Role;
use App\Models\AudiologySession;
use App\Models\AuditLog;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\ReportTemplate;
use App\Models\User;
use App\Services\StorageQuota;
use App\Support\ClinicClock;
use App\Tenancy\TenantContext;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/* Super Admin: one lab's usage, limits and activity. */
new #[Layout('layouts.app')] class extends Component {
    public Lab $lab;

    public function mount(Lab $lab): void
    {
        $this->lab = $lab->load('admin', 'plan');
    }

    public function rendering($view): void
    {
        $view->title($this->lab->name);
    }

    public string $pin = '';

    #[Computed]
    public function offline(): \App\Models\OfflineClinic
    {
        return \App\Models\OfflineClinic::of($this->lab);
    }

    /** Sets or resets the 6-digit PIN used on the clinic's offline laptop. */
    public function savePin(\App\Services\AuditLogger $audit): void
    {
        abort_if($this->lab->is_demo, 403);
        $this->validate(['pin' => \App\Models\OfflineClinic::pinRules()], ['pin.regex' => 'The PIN has 6 digits.'], ['pin' => 'PIN']);
        $this->offline->setPin($this->pin);
        $audit->log('offline.pin_set', $this->lab, 'Offline PIN set by the super admin', labId: $this->lab->id);
        $this->pin = '';
        unset($this->offline, $this->activity);
        $this->dispatch('toast', message: 'PIN saved. The laptop learns it at its next sync.');
    }

    #[Computed]
    public function usage(): array
    {
        return app(TenantContext::class)->run($this->lab->id, function () {
            $quota = app(StorageQuota::class);

            return [
                'patients' => Patient::count(),
                'sessions' => AudiologySession::count(),
                'sessions_30' => AudiologySession::where('session_datetime', '>=', ClinicClock::now()->subDays(30))->count(),
                'portal' => User::where('lab_id', $this->lab->id)->where('role', Role::Customer->value)->count(),
                'templates' => ReportTemplate::count(),
                'storage' => $quota->usedBytes($this->lab),
                'storage_limit' => $quota->limitBytes($this->lab),
                'last_session' => AudiologySession::max('session_datetime'),
            ];
        });
    }

    /** Sessions per month for the last 6 months. */
    #[Computed]
    public function trend(): array
    {
        $counts = app(TenantContext::class)->run($this->lab->id, fn () => AudiologySession::where('session_datetime', '>=', ClinicClock::now()->startOfMonth()->subMonths(5))
            ->get(['session_datetime'])
            ->countBy(fn ($s) => $s->session_datetime->format('Y-m')));

        return collect(range(5, 0))->map(fn ($i) => ClinicClock::now()->startOfMonth()->subMonths($i))
            ->map(fn ($m) => ['label' => $m->format('M'), 'count' => $counts[$m->format('Y-m')] ?? 0])->all();
    }

    #[Computed]
    public function activity()
    {
        return AuditLog::with('user', 'impersonator')->where('lab_id', $this->lab->id)->latest('created_at')->latest('id')->limit(15)->get();
    }
}; ?>

@php
    $u = $this->usage;
    $limit = $lab->plan?->max_patients;
    $max = max(1, collect($this->trend)->max('count'));
@endphp

<div>
    <x-page-header :title="$lab->name" :subtitle="$lab->code.($lab->city ? ' · '.$lab->city : '').' · created '.ClinicClock::show($lab->created_at)->format('d M Y')">
        <a href="{{ route('ops.labs') }}" wire:navigate class="btn btn-light"><i class="ri-arrow-left-line me-1"></i>Labs</a>
        <a href="{{ route('ops.labs', ['edit' => $lab->id]) }}" wire:navigate class="btn btn-light"><i class="ri-pencil-line me-1"></i>Edit</a>
        <a href="{{ route('shop.login', ['lab' => $lab->slug]) }}" target="_blank" rel="noopener" class="btn btn-light"><i class="ri-external-link-line me-1"></i>Sign-in page</a>
        @if ($lab->admin && $lab->hasAccess())
            <form method="POST" action="{{ route('ops.impersonate', $lab) }}">
                @csrf
                <button class="btn btn-primary"><i class="ri-login-box-line me-1"></i>Sign in as lab admin</button>
            </form>
        @endif
    </x-page-header>

    @if ($problem = $lab->accessProblem())
        <div class="alert alert-danger"><i class="ri-error-warning-line me-1"></i>{{ $problem }}</div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Clients" :value="$u['patients'].($limit ? ' / '.$limit : '')" icon="ri-contacts-book-2-line" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Sessions (30 days)" :value="$u['sessions_30']" icon="ri-line-chart-line" tone="info" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Portal accounts" :value="$u['portal']" icon="ri-user-heart-line" tone="success" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Storage" :value="Number::fileSize($u['storage'], $u['storage'] >= 1024 ? 1 : 0).($u['storage_limit'] ? ' / '.Number::fileSize($u['storage_limit']) : '')" icon="ri-hard-drive-2-line" tone="danger" /></div>
    </div>

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title mb-3">Subscription</h5>
                    <dl class="row mb-0 fs-14">
                        <dt class="col-5 text-muted fw-normal">Plan</dt><dd class="col-7">{{ $lab->plan?->name ?? 'None (unlimited)' }}</dd>
                        <dt class="col-5 text-muted fw-normal">Ends</dt><dd class="col-7">{{ $lab->subscription_ends_at?->format('d M Y') ?? 'No end date' }}</dd>
                        <dt class="col-5 text-muted fw-normal">Client limit</dt><dd class="col-7">{{ $limit ?? 'Unlimited' }}</dd>
                        <dt class="col-5 text-muted fw-normal">Storage limit</dt><dd class="col-7">{{ $lab->plan?->max_storage_mb ? $lab->plan->max_storage_mb.' MB' : 'Unlimited' }}</dd>
                        <dt class="col-5 text-muted fw-normal">Status</dt>
                        <dd class="col-7 mb-0">
                            @if (! $lab->is_active) <span class="badge bg-danger-subtle text-danger">Suspended</span>
                            @elseif ($lab->accessProblem()) <span class="badge bg-danger-subtle text-danger">Expired</span>
                            @else <span class="badge bg-success-subtle text-success">Active</span> @endif
                            @if ($lab->is_demo) <span class="badge bg-warning-subtle text-warning">Demo</span> @endif
                        </dd>
                    </dl>
                </div>
            </div>
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title mb-3">Lab admin</h5>
                    @if ($lab->admin)
                        <p class="fw-medium mb-1">{{ $lab->admin->name }}</p>
                        <p class="text-muted mb-1">{{ $lab->admin->email }}</p>
                        <p class="text-muted mb-0 fs-13">{{ $lab->admin->last_login_at ? 'Last signed in '.$lab->admin->last_login_at->diffForHumans() : 'Has never signed in' }}</p>
                    @else
                        <p class="text-danger mb-0">No lab admin. Edit the lab to create one.</p>
                    @endif
                </div>
            </div>
            @unless ($lab->is_demo)
                <div class="card mb-4">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Offline laptop</h5>
                        <p class="text-muted fs-14 mb-3">
                            @if ($this->offline->hasLaptop())
                                {{ $this->offline->laptop_name }}, last sync {{ $this->offline->last_sync_at?->diffForHumans() ?? 'not finished yet' }}.
                            @else
                                Not set up. The clinic finds the installer under Lab settings, Offline.
                            @endif
                        </p>
                        <form wire:submit="savePin" novalidate>
                            <label class="form-label" for="offline-pin">{{ $this->offline->pin_hash ? 'New 6-digit PIN (one is set)' : '6-digit PIN (none yet)' }}</label>
                            <div class="input-group has-validation">
                                <input id="offline-pin" type="text" inputmode="numeric" maxlength="6" autocomplete="off" wire:model="pin" class="form-control @error('pin') is-invalid @enderror">
                                <button type="submit" class="btn btn-primary">Save</button>
                                @error('pin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </form>
                    </div>
                </div>
            @endunless
            <div class="card mb-0">
                <div class="card-body">
                    <h5 class="card-title mb-1">Sessions per month</h5>
                    <p class="text-muted fs-13 mb-3">{{ $u['sessions'] }} in total{{ $u['last_session'] ? ', last on '.\Illuminate\Support\Carbon::parse($u['last_session'])->format('d M Y') : '' }}</p>
                    <div class="d-flex align-items-end gap-2" style="height: 120px" role="img" aria-label="Sessions per month for the last six months">
                        @foreach ($this->trend as $m)
                            <div class="flex-fill text-center" wire:key="trend-{{ $loop->index }}">
                                <div class="fs-12 text-muted mb-1">{{ $m['count'] }}</div>
                                <div class="bg-primary rounded-top mx-auto" style="width: 70%; height: {{ max(2, round($m['count'] / $max * 80)) }}px"></div>
                                <div class="fs-12 text-muted mt-1">{{ $m['label'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-8">
            <div class="card mb-0 h-100">
                <div class="card-header d-flex align-items-center">
                    <h5 class="card-title mb-0 flex-grow-1">Recent activity</h5>
                    <a href="{{ route('ops.audit', ['lab' => $lab->id]) }}" wire:navigate class="btn btn-sm btn-light">Full audit log</a>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <tbody>
                            @forelse ($this->activity as $log)
                                <tr wire:key="act-{{ $log->id }}">
                                    <td class="text-nowrap text-muted fs-13">{{ ClinicClock::show($log->created_at)->format('d M H:i') }}</td>
                                    <td><code class="fs-12">{{ $log->action }}</code></td>
                                    <td class="oto-cell-wrap">
                                        {{ $log->description }}
                                        @if ($log->impersonator)
                                            <span class="badge bg-info-subtle text-info ms-1" title="Done by {{ $log->impersonator->name }} while signed in as the lab admin">support</span>
                                        @endif
                                    </td>
                                    <td class="text-muted fs-13">{{ $log->user?->name ?? 'System' }}</td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-muted py-5">No activity yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
