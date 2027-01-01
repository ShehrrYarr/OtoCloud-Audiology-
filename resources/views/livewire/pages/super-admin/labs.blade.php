<?php

use App\Actions\Labs\ProvisionLab;
use App\Enums\Role;
use App\Models\Lab;
use App\Models\Plan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Super Admin: labs (tenants). Creating a lab provisions its one lab admin.
 */
new #[Layout('layouts.app')] class extends Component {
    use WithPagination;

    protected string $paginationTheme = 'bootstrap';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'plan')]
    public string $planFilter = '';

    /** Lab being edited (null = creating). */
    public ?int $editingId = null;

    public array $lab = [];

    public array $admin = [];

    public ?int $resetLabId = null;

    /** Shown once after a password is generated. */
    public ?string $revealedPassword = null;

    public ?int $deleteLabId = null;

    public string $deleteConfirm = '';

    public function mount(): void
    {
        if ($edit = request()->integer('edit')) {
            $this->edit($edit);
        }
    }

    public function rendering($view): void
    {
        $view->title('Labs');
    }

    public function updating($property): void
    {
        if (in_array($property, ['search', 'status', 'planFilter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function labs()
    {
        $term = trim($this->search);

        return Lab::query()
            ->with(['admin', 'plan'])
            ->withCount(['patients', 'audiologySessions'])
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")->orWhere('city', 'like', "%{$term}%")
                ->orWhereHas('admin', fn ($q) => $q->where('email', 'like', "%{$term}%"))))
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true)->where(fn ($q) => $q->whereNull('subscription_ends_at')->orWhereDate('subscription_ends_at', '>=', ClinicClock::today())))
            ->when($this->status === 'suspended', fn ($q) => $q->where('is_active', false))
            ->when($this->status === 'expired', fn ($q) => $q->whereDate('subscription_ends_at', '<', ClinicClock::today()))
            ->when($this->status === 'expiring', fn ($q) => $q->whereDate('subscription_ends_at', '>=', ClinicClock::today())->whereDate('subscription_ends_at', '<=', ClinicClock::now()->addDays(30)))
            ->when($this->status === 'demo', fn ($q) => $q->where('is_demo', true))
            ->when($this->planFilter !== '', fn ($q) => $this->planFilter === 'none' ? $q->whereNull('plan_id') : $q->where('plan_id', $this->planFilter))
            ->orderBy('name')
            ->paginate(15);
    }

    #[Computed]
    public function plans()
    {
        return Plan::orderBy('name')->get();
    }

    /* ---------- create / edit ---------- */

    public function create(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->lab = ['name' => '', 'slug' => '', 'code' => '', 'email' => '', 'phone' => '', 'address' => '', 'city' => '', 'plan_id' => (string) ($this->plans->first()?->id ?? ''), 'subscription_ends_at' => '', 'is_active' => true];
        $this->admin = ['name' => '', 'email' => '', 'phone' => '', 'password' => $this->generatePassword()];
        $this->dispatch('open-modal', name: 'lab-form');
    }

    public function edit(int $id): void
    {
        $this->resetValidation();
        $lab = Lab::with('admin')->findOrFail($id);
        $this->editingId = $lab->id;
        $this->lab = [
            'name' => $lab->name, 'slug' => $lab->slug, 'code' => $lab->code, 'email' => (string) $lab->email, 'phone' => (string) $lab->phone,
            'address' => (string) $lab->address, 'city' => (string) $lab->city, 'plan_id' => (string) ($lab->plan_id ?? ''),
            'subscription_ends_at' => $lab->subscription_ends_at?->format('Y-m-d') ?? '', 'is_active' => $lab->is_active,
        ];
        $this->admin = ['name' => (string) $lab->admin?->name, 'email' => (string) $lab->admin?->email, 'phone' => (string) $lab->admin?->phone, 'password' => $lab->admin ? '' : $this->generatePassword()];
        $this->dispatch('open-modal', name: 'lab-form');
    }

    public function save(ProvisionLab $provision, AuditLogger $audit): void
    {
        $this->lab['code'] = Str::upper(trim((string) ($this->lab['code'] ?? '')));
        // The shop's address (/{slug}): from the name unless typed; fixed afterwards, renames don't change it.
        $this->lab['slug'] = Str::lower(trim((string) ($this->lab['slug'] ?? ''), " /-\t"));
        if ($this->lab['slug'] === '' && trim((string) ($this->lab['name'] ?? '')) !== '') {
            $this->lab['slug'] = $provision->uniqueSlug($this->lab['name'], $this->editingId);
        }
        $this->admin['email'] = Str::lower(trim((string) ($this->admin['email'] ?? '')));
        $existingAdmin = $this->editingId ? Lab::find($this->editingId)?->admin : null;

        $data = $this->validate([
            'lab.name' => ['required', 'string', 'max:120'],
            'lab.code' => ['required', 'regex:/^[A-Z0-9]{2,10}$/', Rule::unique('labs', 'code')->ignore($this->editingId)],
            'lab.slug' => ['required', 'string', 'max:60', 'regex:/^'.Lab::SLUG_FORMAT.'$/', Rule::notIn(Lab::RESERVED_SLUGS), Rule::unique('labs', 'slug')->ignore($this->editingId)],
            'lab.email' => ['nullable', 'email', 'max:255'],
            'lab.phone' => ['nullable', 'string', 'max:30'],
            'lab.address' => ['nullable', 'string', 'max:255'],
            'lab.city' => ['nullable', 'string', 'max:80'],
            'lab.plan_id' => ['nullable', Rule::exists('plans', 'id')],
            'lab.subscription_ends_at' => ['nullable', 'date'],
            'lab.is_active' => ['boolean'],
            'admin.name' => ['required', 'string', 'max:120'],
            'admin.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existingAdmin?->id)],
            'admin.phone' => ['nullable', 'string', 'max:30'],
            'admin.password' => [$existingAdmin ? 'nullable' : 'required', PasswordRule::defaults()],
        ], [
            'lab.code.regex' => 'Use 2–10 capital letters or digits, e.g. HLC.',
            'lab.slug.regex' => 'Use lowercase letters, digits and single hyphens, e.g. audiology-center-bahawalpur.',
            'lab.slug.not_in' => 'That address is used by OtoCloud itself. Choose another.',
        ], [
            'lab.name' => 'lab name', 'lab.slug' => 'web address', 'lab.code' => 'lab code', 'lab.email' => 'lab email', 'lab.plan_id' => 'plan',
            'lab.subscription_ends_at' => 'subscription end', 'admin.name' => 'admin name', 'admin.email' => 'admin email', 'admin.password' => 'password',
        ]);

        $labData = collect($data['lab'])->map(fn ($v) => $v === '' ? null : $v)->all();
        $labData['is_active'] = (bool) ($data['lab']['is_active'] ?? true);
        $adminData = collect($data['admin'])->map(fn ($v) => $v === '' ? null : $v)->all();

        if ($this->editingId === null) {
            $lab = $provision->handle($labData, $adminData);
            $this->revealedPassword = $adminData['password'];
            $message = "Lab {$lab->name} created.";
        } else {
            $lab = Lab::findOrFail($this->editingId);
            DB::transaction(function () use ($lab, $labData, $adminData, $existingAdmin, $provision) {
                $lab->update($labData);

                if ($existingAdmin) {
                    $existingAdmin->update(array_filter([
                        'name' => $adminData['name'], 'email' => $adminData['email'], 'phone' => $adminData['phone'],
                        'password' => $adminData['password'],
                    ], fn ($v) => $v !== null) + ['phone' => $adminData['phone']]);
                } else {
                    $provision->createAdmin($lab, $adminData);
                }
            });
            $this->revealedPassword = $adminData['password'];
            $audit->log('lab.updated', $lab, "Lab {$lab->name} updated", labId: $lab->id);
            $message = 'Lab updated.';
        }

        $this->dispatch('close-modal', name: 'lab-form');
        $this->dispatch('toast', message: $message);
        if ($this->revealedPassword) {
            $this->resetLabId = $lab->id;
            $this->dispatch('open-modal', name: 'password-revealed');
        }
        unset($this->labs);
    }

    /* ---------- status ---------- */

    public function toggleActive(int $id, AuditLogger $audit): void
    {
        $lab = Lab::findOrFail($id);
        $lab->update(['is_active' => ! $lab->is_active]);
        $audit->log($lab->is_active ? 'lab.activated' : 'lab.suspended', $lab, ($lab->is_active ? 'Lab activated: ' : 'Lab suspended: ').$lab->name, labId: $lab->id);
        $this->dispatch('toast', message: $lab->is_active ? "{$lab->name} is active again." : "{$lab->name} is suspended; its users are signed out.", type: $lab->is_active ? 'success' : 'warning');
        unset($this->labs);
    }

    /* ---------- lab admin password ---------- */

    public function askReset(int $id): void
    {
        $this->resetLabId = Lab::findOrFail($id)->id;
        $this->revealedPassword = null;
        $this->dispatch('open-modal', name: 'reset-password');
    }

    public function generateNewPassword(AuditLogger $audit): void
    {
        $lab = Lab::with('admin')->findOrFail($this->resetLabId);
        abort_unless($lab->admin, 404);

        $password = $this->generatePassword();
        $lab->admin->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $lab->admin->id)->delete();

        $audit->log('lab.admin_password_reset', $lab->admin, "Password reset for {$lab->admin->email}", labId: $lab->id);
        $this->revealedPassword = $password;
        $this->dispatch('close-modal', name: 'reset-password');
        $this->dispatch('open-modal', name: 'password-revealed');
    }

    public function emailResetLink(AuditLogger $audit): void
    {
        $lab = Lab::with('admin')->findOrFail($this->resetLabId);
        abort_unless($lab->admin, 404);

        $status = Password::sendResetLink(['email' => $lab->admin->email]);
        $audit->log('lab.admin_reset_link', $lab->admin, "Reset link emailed to {$lab->admin->email}", labId: $lab->id);

        $this->dispatch('close-modal', name: 'reset-password');
        $this->dispatch('toast', message: $status === Password::RESET_LINK_SENT ? "Reset link sent to {$lab->admin->email}." : __($status), type: $status === Password::RESET_LINK_SENT ? 'success' : 'warning');
    }

    /* ---------- delete ---------- */

    public function askDelete(int $id): void
    {
        $lab = Lab::findOrFail($id);
        abort_if($lab->is_demo, 403);
        $this->deleteLabId = $lab->id;
        $this->deleteConfirm = '';
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'delete-lab');
    }

    public function delete(AuditLogger $audit): void
    {
        $lab = Lab::findOrFail($this->deleteLabId);
        abort_if($lab->is_demo, 403);

        if (Str::upper(trim($this->deleteConfirm)) !== $lab->code) {
            $this->addError('deleteConfirm', "Type {$lab->code} to confirm.");

            return;
        }

        $audit->log('lab.deleted', null, "Lab {$lab->name} ({$lab->code}) deleted with all of its data", ['lab_id' => $lab->id]);
        $lab->delete();
        \App\Support\LabFiles::disk()->deleteDirectory("labs/{$lab->id}");

        $this->deleteLabId = null;
        $this->dispatch('close-modal', name: 'delete-lab');
        $this->dispatch('toast', message: "{$lab->name} deleted.", type: 'secondary');
        unset($this->labs);
    }

    public function generatePassword(): string
    {
        // Letters + digits, no look-alikes; always satisfies the password policy.
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
        $digits = '23456789';
        $chars = collect(range(1, 8))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])
            ->merge(collect(range(1, 4))->map(fn () => $digits[random_int(0, strlen($digits) - 1)]))
            ->shuffle()->implode('');

        return substr($chars, 0, 4).'-'.substr($chars, 4, 4).'-'.substr($chars, 8);
    }

    public function refreshPassword(): void
    {
        $this->admin['password'] = $this->generatePassword();
    }
}; ?>

@php
    $resetLab = $resetLabId ? \App\Models\Lab::with('admin')->find($resetLabId) : null;
    $deleteLab = $deleteLabId ? \App\Models\Lab::withCount(['patients', 'audiologySessions'])->find($deleteLabId) : null;
@endphp

<div>
    <x-page-header title="Labs" subtitle="Every tenant on OtoCloud. Each lab has exactly one lab admin.">
        <button type="button" class="btn btn-primary" wire:click="create"><i class="ri-add-line me-1"></i>New lab</button>
    </x-page-header>

    @if (session('status'))
        <div class="alert alert-warning">{{ session('status') }}</div>
    @endif

    <div class="card mb-0">
        <div class="card-header d-flex flex-wrap gap-2 align-items-center">
            <div class="form-icon flex-grow-1" style="max-width: 22rem">
                <input type="search" wire:model.live.debounce.300ms="search" class="form-control form-control-icon" placeholder="Search name, code, city or admin email…" aria-label="Search labs">
                <i class="ri-search-2-line text-muted"></i>
            </div>
            <select wire:model.live="status" class="form-select w-auto" aria-label="Status">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
                <option value="expiring">Expiring in 30 days</option>
                <option value="expired">Subscription ended</option>
                <option value="demo">Demo</option>
            </select>
            <select wire:model.live="planFilter" class="form-select w-auto" aria-label="Plan">
                <option value="">All plans</option>
                @foreach ($this->plans as $plan)
                    <option value="{{ $plan->id }}" wire:key="pf-{{ $plan->id }}">{{ $plan->name }}</option>
                @endforeach
                <option value="none">No plan</option>
            </select>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-body-tertiary">
                    <tr>
                        <th scope="col">Lab</th>
                        <th scope="col">Lab admin</th>
                        <th scope="col">Plan</th>
                        <th scope="col">Usage</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->labs as $row)
                        @php($limit = $row->plan?->max_patients)
                        <tr wire:key="lab-{{ $row->id }}">
                            <td>
                                <a href="{{ route('ops.labs.show', $row) }}" wire:navigate class="fw-medium text-reset">{{ $row->name }}</a>
                                <div class="fs-12 text-muted">{{ $row->code }}{{ $row->city ? ' · '.$row->city : '' }}</div>
                                <a href="{{ route('shop.login', ['lab' => $row->slug]) }}" target="_blank" rel="noopener" class="fs-12 text-break">/{{ $row->slug }} <i class="ri-external-link-line" aria-hidden="true"></i><span class="visually-hidden">(opens the lab's sign-in page in a new tab)</span></a>
                            </td>
                            <td>
                                @if ($row->admin)
                                    <div>{{ $row->admin->name }}</div>
                                    <div class="fs-12 text-muted">{{ $row->admin->email }} · {{ $row->admin->last_login_at ? 'seen '.$row->admin->last_login_at->diffForHumans() : 'never signed in' }}</div>
                                @else
                                    <span class="badge bg-danger-subtle text-danger">No lab admin</span>
                                @endif
                            </td>
                            <td>
                                <div>{{ $row->plan?->name ?? '—' }}</div>
                                @if ($row->subscription_ends_at)
                                    <div @class(['fs-12', 'text-danger' => $row->subscriptionEnded(), 'text-warning' => ! $row->subscriptionEnded() && $row->subscription_ends_at->lte(ClinicClock::now()->addDays(30)), 'text-muted' => $row->subscription_ends_at->gt(today()->addDays(30))])>
                                        until {{ $row->subscription_ends_at->format('d M Y') }}
                                    </div>
                                @endif
                            </td>
                            <td style="min-width: 10rem">
                                <div class="fs-13">{{ $row->patients_count }}{{ $limit ? ' / '.$limit : '' }} clients · {{ $row->audiology_sessions_count }} sessions</div>
                                @if ($limit)
                                    <div class="progress mt-1" style="height: 4px" role="progressbar" aria-label="Client limit used" aria-valuenow="{{ min(100, round($row->patients_count / $limit * 100)) }}" aria-valuemin="0" aria-valuemax="100">
                                        <div @class(['progress-bar', 'bg-danger' => $row->patients_count >= $limit, 'bg-warning' => $row->patients_count < $limit && $row->patients_count >= $limit * 0.8]) style="width: {{ min(100, round($row->patients_count / $limit * 100)) }}%"></div>
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if (! $row->is_active)
                                    <span class="badge bg-danger-subtle text-danger">Suspended</span>
                                @elseif ($row->subscriptionEnded())
                                    <span class="badge bg-danger-subtle text-danger">Expired</span>
                                @else
                                    <span class="badge bg-success-subtle text-success">Active</span>
                                @endif
                                @if ($row->is_demo)
                                    <span class="badge bg-warning-subtle text-warning">Demo</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <form method="POST" action="{{ route('ops.impersonate', $row) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-light" title="Sign in as the lab admin (logged)" @disabled(! $row->admin || ! $row->hasAccess())><i class="ri-login-box-line"></i></button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-light" wire:click="edit({{ $row->id }})" title="Edit"><i class="ri-pencil-line"></i></button>
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" aria-expanded="false" title="More"><i class="ri-more-2-fill"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><a class="dropdown-item" href="{{ route('ops.labs.show', $row) }}" wire:navigate><i class="ri-bar-chart-box-line me-2"></i>Usage &amp; activity</a></li>
                                            <li><button type="button" class="dropdown-item" wire:click="askReset({{ $row->id }})" @disabled(! $row->admin)><i class="ri-key-2-line me-2"></i>Reset admin password</button></li>
                                            <li>
                                                <button type="button" class="dropdown-item"
                                                        x-on:click="otoConfirm(@js(($row->is_active ? 'Suspend ' : 'Activate ').$row->name.'?'), @js($row->is_active ? 'Its admin and patients are signed out and cannot sign in until you activate it again.' : 'Its users can sign in again.'), @js($row->is_active ? 'Suspend' : 'Activate')).then(ok => ok && $wire.toggleActive({{ $row->id }}))">
                                                    <i class="{{ $row->is_active ? 'ri-pause-circle-line' : 'ri-play-circle-line' }} me-2"></i>{{ $row->is_active ? 'Suspend' : 'Activate' }}
                                                </button>
                                            </li>
                                            @unless ($row->is_demo)
                                                <li><hr class="dropdown-divider"></li>
                                                <li><button type="button" class="dropdown-item text-danger" wire:click="askDelete({{ $row->id }})"><i class="ri-delete-bin-line me-2"></i>Delete lab</button></li>
                                            @endunless
                                        </ul>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">No labs match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->labs->hasPages())
            <div class="card-footer">{{ $this->labs->links() }}</div>
        @endif
    </div>

    {{-- Create / edit --}}
    <x-modal name="lab-form" :title="$editingId ? 'Edit lab' : 'New lab'" size="lg">
        <form wire:submit="save" id="lab-form">
            <div class="modal-body">
                <h6 class="fw-semibold mb-3">Lab</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label" for="lf-name">Name <span class="text-danger">*</span></label>
                        <input id="lf-name" type="text" wire:model="lab.name" class="form-control @error('lab.name') is-invalid @enderror">
                        @error('lab.name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="lf-slug">Web address</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text text-muted">{{ url('/') }}/</span>
                            <input id="lf-slug" type="text" wire:model="lab.slug" class="form-control @error('lab.slug') is-invalid @enderror" maxlength="60"
                                   placeholder="from the name, e.g. audiology-center-bahawalpur" aria-describedby="lf-slug-help">
                            @error('lab.slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-text" id="lf-slug-help">The lab's own sign-in page and workspace. Leave empty to use the name. Renaming the lab later doesn't change it; changing it here breaks links the lab has already shared.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="lf-code">Code <span class="text-danger">*</span></label>
                        <input id="lf-code" type="text" wire:model="lab.code" class="form-control text-uppercase @error('lab.code') is-invalid @enderror" maxlength="10" placeholder="HLC">
                        @error('lab.code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lf-email">Email</label>
                        <input id="lf-email" type="email" wire:model="lab.email" class="form-control @error('lab.email') is-invalid @enderror">
                        @error('lab.email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lf-phone">Phone</label>
                        <input id="lf-phone" type="text" wire:model="lab.phone" class="form-control">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="lf-address">Address</label>
                        <input id="lf-address" type="text" wire:model="lab.address" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="lf-city">City</label>
                        <input id="lf-city" type="text" wire:model="lab.city" class="form-control">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="lf-plan">Plan</label>
                        <select id="lf-plan" wire:model="lab.plan_id" class="form-select @error('lab.plan_id') is-invalid @enderror">
                            <option value="">No plan (unlimited)</option>
                            @foreach ($this->plans as $plan)
                                <option value="{{ $plan->id }}" wire:key="lp-{{ $plan->id }}">{{ $plan->name }}{{ $plan->is_active ? '' : ' (retired)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="lf-ends">Subscription ends</label>
                        <input id="lf-ends" type="date" wire:model="lab.subscription_ends_at" class="form-control @error('lab.subscription_ends_at') is-invalid @enderror">
                        @error('lab.subscription_ends_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="lf-active" wire:model="lab.is_active">
                            <label class="form-check-label" for="lf-active">Active</label>
                        </div>
                    </div>
                </div>

                <h6 class="fw-semibold mb-1">Lab admin</h6>
                <p class="text-muted fs-13 mb-3">The lab's single administrator account. {{ $editingId ? 'Leave the password empty to keep it.' : 'Share the password securely; they can change it from "Forgot password".' }}</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="af-name">Name <span class="text-danger">*</span></label>
                        <input id="af-name" type="text" wire:model="admin.name" class="form-control @error('admin.name') is-invalid @enderror">
                        @error('admin.name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="af-email">Sign-in email <span class="text-danger">*</span></label>
                        <input id="af-email" type="email" wire:model="admin.email" class="form-control @error('admin.email') is-invalid @enderror">
                        @error('admin.email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="af-phone">Phone</label>
                        <input id="af-phone" type="text" data-dashes="phone" wire:model="admin.phone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="af-password">Password @if (! $editingId)<span class="text-danger">*</span>@endif</label>
                        <div class="input-group has-validation">
                            <input id="af-password" type="text" wire:model="admin.password" class="form-control font-monospace @error('admin.password') is-invalid @enderror" autocomplete="new-password">
                            <button type="button" class="btn btn-light" wire:click="refreshPassword" title="Generate"><i class="ri-refresh-line"></i></button>
                            @error('admin.password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'lab-form' })">Cancel</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $editingId ? 'Save changes' : 'Create lab' }}</button>
            </div>
        </form>
    </x-modal>

    {{-- Reset admin password --}}
    <x-modal name="reset-password" title="Reset lab admin password">
        <div class="modal-body">
            @if ($resetLab?->admin)
                <p class="mb-3">Choose how <strong>{{ $resetLab->admin->name }}</strong> ({{ $resetLab->admin->email }}) of {{ $resetLab->name }} gets a new password.</p>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-light text-start" wire:click="emailResetLink">
                        <i class="ri-mail-send-line me-2"></i><strong>Email a reset link</strong>
                        <span class="d-block fs-12 text-muted ms-4">They choose their own password. Their current password keeps working until then.</span>
                    </button>
                    <button type="button" class="btn btn-light text-start" wire:click="generateNewPassword">
                        <i class="ri-key-2-line me-2"></i><strong>Generate a new password now</strong>
                        <span class="d-block fs-12 text-muted ms-4">The old password stops working and they are signed out. You'll see the new one once.</span>
                    </button>
                </div>
            @endif
        </div>
    </x-modal>

    {{-- Generated password, shown once --}}
    <x-modal name="password-revealed" title="Lab admin password">
        <div class="modal-body">
            @if ($revealedPassword && $resetLab?->admin)
                <p>Give this password to <strong>{{ $resetLab->admin->name }}</strong> ({{ $resetLab->admin->email }}). It won't be shown again.</p>
                <div class="input-group" x-data="{ copied: false }">
                    <input type="text" class="form-control font-monospace fs-5" value="{{ $revealedPassword }}" readonly x-ref="pw" aria-label="New password">
                    <button type="button" class="btn btn-primary" x-on:click="navigator.clipboard.writeText($refs.pw.value); copied = true; setTimeout(() => copied = false, 1500)">
                        <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                    </button>
                </div>
            @endif
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'password-revealed' }); $wire.set('revealedPassword', null)">Done</button>
        </div>
    </x-modal>

    {{-- Delete --}}
    <x-modal name="delete-lab" title="Delete lab">
        <form wire:submit="delete">
            <div class="modal-body">
                @if ($deleteLab)
                    <div class="alert alert-danger">
                        This permanently deletes <strong>{{ $deleteLab->name }}</strong>: its lab admin, {{ $deleteLab->patients_count }} clients,
                        {{ $deleteLab->audiology_sessions_count }} sessions, portal logins, templates and uploaded files. It cannot be undone.
                    </div>
                    <label class="form-label" for="del-confirm">Type <strong>{{ $deleteLab->code }}</strong> to confirm</label>
                    <input id="del-confirm" type="text" wire:model="deleteConfirm" class="form-control text-uppercase @error('deleteConfirm') is-invalid @enderror" autocomplete="off">
                    @error('deleteConfirm') <div class="invalid-feedback">{{ $message }}</div> @enderror
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'delete-lab' })">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete permanently</button>
            </div>
        </form>
    </x-modal>
</div>
