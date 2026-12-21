<?php

use App\Models\Plan;
use App\Services\AuditLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/* Super Admin: subscription plans and their limits (no payments). */
new #[Layout('layouts.app')] #[Title('Plans & limits')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $max_patients = '';

    public string $max_storage_mb = '';

    public bool $is_active = true;

    #[Computed]
    public function plans()
    {
        return Plan::withCount('labs')->orderByRaw('max_patients is null')->orderBy('max_patients')->get();
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'description', 'max_patients', 'max_storage_mb');
        $this->is_active = true;
        $this->dispatch('open-modal', name: 'plan-form');
    }

    public function edit(int $id): void
    {
        $this->resetValidation();
        $plan = Plan::findOrFail($id);
        $this->editingId = $plan->id;
        $this->name = $plan->name;
        $this->description = (string) $plan->description;
        $this->max_patients = (string) ($plan->max_patients ?? '');
        $this->max_storage_mb = (string) ($plan->max_storage_mb ?? '');
        $this->is_active = $plan->is_active;
        $this->dispatch('open-modal', name: 'plan-form');
    }

    public function save(AuditLogger $audit): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
            'max_patients' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_storage_mb' => ['nullable', 'integer', 'min:10', 'max:10000000'],
            'is_active' => ['boolean'],
        ], [], ['max_patients' => 'client limit', 'max_storage_mb' => 'storage limit']);

        $data = collect($data)->map(fn ($v) => $v === '' ? null : $v)->all();

        if ($this->editingId) {
            $plan = Plan::findOrFail($this->editingId);
            $plan->update($data);
            $audit->log('plan.updated', $plan, "Plan {$plan->name} updated", $data);
        } else {
            $plan = Plan::create([...$data, 'slug' => $this->uniqueSlug($data['name'])]);
            $audit->log('plan.created', $plan, "Plan {$plan->name} created", $data);
        }

        $this->dispatch('close-modal', name: 'plan-form');
        $this->dispatch('toast', message: 'Plan saved.');
        unset($this->plans);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $plan = Plan::withCount('labs')->findOrFail($id);

        if ($plan->labs_count > 0) {
            $this->dispatch('toast', message: "{$plan->name} is used by {$plan->labs_count} lab(s). Retire it instead, or move those labs first.", type: 'warning');

            return;
        }

        $audit->log('plan.deleted', null, "Plan {$plan->name} deleted");
        $plan->delete();
        $this->dispatch('toast', message: 'Plan deleted.', type: 'secondary');
        unset($this->plans);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;
        for ($i = 2; Plan::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}; ?>

<div>
    <x-page-header title="Plans & limits" subtitle="Limits apply as soon as a lab is on the plan. Payments are handled outside OtoCloud.">
        <button type="button" class="btn btn-primary" wire:click="create"><i class="ri-add-line me-1"></i>New plan</button>
    </x-page-header>

    <div class="row g-4">
        @foreach ($this->plans as $plan)
            <div class="col-md-6 col-xl-4" wire:key="plan-{{ $plan->id }}">
                <div @class(['card h-100 mb-0', 'opacity-75' => ! $plan->is_active])>
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-start mb-2">
                            <h4 class="mb-0 flex-grow-1">{{ $plan->name }}</h4>
                            @unless ($plan->is_active) <span class="badge bg-secondary-subtle text-secondary">Retired</span> @endunless
                        </div>
                        <p class="text-muted mb-4">{{ $plan->description ?: '—' }}</p>
                        <ul class="list-unstyled mb-4 fs-14">
                            <li class="mb-2"><i class="ri-contacts-book-2-line text-primary me-2"></i>{{ $plan->max_patients ? number_format($plan->max_patients).' clients' : 'Unlimited clients' }}</li>
                            <li class="mb-2"><i class="ri-hard-drive-2-line text-primary me-2"></i>{{ $plan->max_storage_mb ? \Illuminate\Support\Number::fileSize($plan->max_storage_mb * 1024 * 1024).' storage' : 'Unlimited storage' }}</li>
                            <li><i class="ri-building-2-line text-primary me-2"></i>{{ $plan->labs_count }} {{ Str::plural('lab', $plan->labs_count) }}</li>
                        </ul>
                        <div class="mt-auto d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-light" wire:click="edit({{ $plan->id }})"><i class="ri-pencil-line me-1"></i>Edit</button>
                            <a href="{{ route('ops.labs', ['plan' => $plan->id]) }}" wire:navigate class="btn btn-sm btn-light">Labs</a>
                            @if ($plan->labs_count === 0)
                                <button type="button" class="btn btn-sm btn-light text-danger ms-auto" aria-label="Delete plan {{ $plan->name }}" title="Delete plan"
                                        x-on:click="otoConfirm('Delete {{ e($plan->name) }}?', 'No lab uses this plan.', 'Delete').then(ok => ok && $wire.delete({{ $plan->id }}))"><i class="ri-delete-bin-line"></i></button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <x-modal name="plan-form" :title="$editingId ? 'Edit plan' : 'New plan'">
        <form wire:submit="save">
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="pl-name">Name <span class="text-danger">*</span></label>
                    <input id="pl-name" type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pl-desc">Description</label>
                    <input id="pl-desc" type="text" wire:model="description" class="form-control">
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="pl-patients">Client limit</label>
                        <input id="pl-patients" type="number" min="1" wire:model="max_patients" class="form-control @error('max_patients') is-invalid @enderror" placeholder="Unlimited">
                        @error('max_patients') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="pl-storage">Storage (MB)</label>
                        <input id="pl-storage" type="number" min="10" wire:model="max_storage_mb" class="form-control @error('max_storage_mb') is-invalid @enderror" placeholder="Unlimited">
                        @error('max_storage_mb') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="pl-active" wire:model="is_active">
                    <label class="form-check-label" for="pl-active">Offered to new labs</label>
                </div>
                <p class="text-muted fs-13 mt-3 mb-0">Lowering a limit never deletes data: a lab over its limit just can't add more clients or files.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'plan-form' })">Cancel</button>
                <button type="submit" class="btn btn-primary">Save plan</button>
            </div>
        </form>
    </x-modal>
</div>
