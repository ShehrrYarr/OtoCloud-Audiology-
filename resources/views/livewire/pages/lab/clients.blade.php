<?php

use App\Livewire\Forms\PatientForm;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\AuditLogger;
use App\Services\PortalAccountManager;
use App\Support\ClientOptions;
use App\Support\DoctorNames;
use App\Support\Identifiers;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/*
 * OtoAccess "Clients" screen: toolbar, the full client form, the client grid
 * and the Journal tab. ?client= keeps the selected client in the URL.
 */
new #[Layout('layouts.app')] #[Title('Clients & Journal')] class extends Component {
    use WithFileUploads, WithPagination;

    protected string $paginationTheme = 'bootstrap';

    public PatientForm $form;

    #[Url(as: 'client', history: true)]
    public ?int $selectedId = null;

    #[Url(except: 'clients')]
    public string $tab = 'clients';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Client list filtered to one referring doctor (?doctor=). */
    #[Url(as: 'doctor', except: '')]
    public string $doctorFilter = '';

    public string $sortField = 'person_id';

    public string $sortDirection = 'desc';

    /** Picture chosen in the form but not saved yet. */
    public $picture = null;

    public bool $removePicture = false;

    public string $portalPassword = '';

    public function mount(): void
    {
        $patient = $this->selectedId ? Patient::find($this->selectedId) : null;

        if ($patient) {
            $this->authorize('view', $patient);
            $this->form->load($patient);
        } else {
            $this->selectedId = null;
            $this->form->startNew();
        }
    }

    #[Computed]
    public function patients()
    {
        $term = trim($this->search);
        $digits = Identifiers::digits($term);

        // Digits typed like a local mobile (03xx…) are stored as +923xx…
        $phoneDigits = str_starts_with($digits, '0') ? '92'.substr($digits, 1) : $digits;
        $searchDigits = strlen($digits) >= 4 && ! preg_match('/[a-z]/i', $term);

        return Patient::query()
            ->when($term !== '', fn ($query) => $query->where(function ($query) use ($term, $digits, $phoneDigits, $searchDigits) {
                // Every word must match somewhere, so "Aswad Fatima" finds first + last name…
                $query->where(function ($query) use ($term) {
                    foreach (preg_split('/\s+/', $term) as $word) {
                        $query->where(fn ($q) => $q->where('person_id', 'like', "%{$word}%")
                            ->orWhere('first_name', 'like', "%{$word}%")
                            ->orWhere('last_name', 'like', "%{$word}%")
                            ->orWhere('city', 'like', "%{$word}%")
                            ->orWhere('email', 'like', "%{$word}%"));
                    }
                });

                // …and a number may also be a phone or CNIC typed with dashes or spaces.
                if ($searchDigits) {
                    $query->orWhere('mobile', 'like', "%{$phoneDigits}%")
                        ->orWhere('phone', 'like', "%{$phoneDigits}%")
                        ->orWhere('cnic', 'like', "%{$digits}%");
                }
            }))
            ->when($this->doctorFilter !== '', fn ($query) => $query->where('referring_doctor_id', (int) $this->doctorFilter))
            ->orderBy($this->sortField, $this->sortDirection)
            ->orderBy('id', 'desc')
            ->paginate(12);
    }

    #[Computed]
    public function selected(): ?Patient
    {
        return $this->selectedId ? Patient::with('user')->find($this->selectedId) : null;
    }

    /** Choices for "Referred by": active doctors, plus this client's own even if archived. */
    #[Computed]
    public function doctorOptions(): array
    {
        $current = $this->form->referring_doctor_id;

        return Doctor::query()
            ->where(fn ($q) => $q->whereNull('archived_at')->when($current, fn ($q) => $q->orWhere('id', $current)))
            ->orderBy('search_key')
            ->get()
            ->map(fn (Doctor $d) => self::doctorOption($d))
            ->all();
    }

    /** Doctors that referred at least one client, for the list filter. */
    #[Computed]
    public function referringDoctors()
    {
        return Doctor::query()->whereHas('patients')->orderBy('search_key')->get(['id', 'name', 'archived_at']);
    }

    public static function doctorOption(Doctor $doctor): array
    {
        return [
            'id' => $doctor->id, 'name' => $doctor->name, 'key' => $doctor->search_key,
            'details' => $doctor->details, 'archived' => $doctor->isArchived(),
        ];
    }

    /**
     * "+ Add 'Dr. X'" in the Referred by list. Answers the new doctor, or the similar
     * doctors already in the list (unless $force) so the user can pick one instead.
     */
    public function quickAddDoctor(string $name, bool $force = false): array
    {
        $this->authorize('create', Doctor::class);

        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if (mb_strlen(DoctorNames::key($name)) < 3 || mb_strlen($name) > 120) {
            return ['error' => 'Type the doctor\'s name (3 to 120 characters).'];
        }

        if (! $force) {
            $similar = DoctorNames::similar($name);
            if ($similar->isNotEmpty()) {
                return ['similar' => $similar->map(fn (Doctor $d) => self::doctorOption($d))->all()];
            }
        }

        $doctor = Doctor::create(['name' => $name]);
        app(AuditLogger::class)->log('doctor.created', $doctor, 'Doctor added from the client form: '.$doctor->name);
        unset($this->doctorOptions);

        return ['doctor' => self::doctorOption($doctor)];
    }

    public function updatedDoctorFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function categories(): array
    {
        return ClientOptions::categories(auth()->user()->lab);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        abort_unless(in_array($field, ['person_id', 'first_name', 'last_name', 'phone', 'mobile', 'city'], true), 400);

        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;
    }

    public function select(int $id): void
    {
        $patient = Patient::findOrFail($id);
        $this->authorize('view', $patient);

        $this->selectedId = $patient->id;
        $this->form->load($patient);
        $this->reset('picture', 'removePicture');
        unset($this->selected);
    }

    public function newClient(): void
    {
        $this->authorize('create', Patient::class);

        $this->selectedId = null;
        $this->tab = 'clients';
        $this->form->startNew();
        $this->reset('picture', 'removePicture');
        unset($this->selected);
        $this->dispatch('focus-first-name');
    }

    public function save(AuditLogger $audit, PortalAccountManager $portal): void
    {
        $creating = $this->selectedId === null;

        if ($creating) {
            $this->authorize('create', Patient::class);
            $this->ensureWithinPlanLimit();
        } else {
            $this->authorize('update', $this->selected);
        }

        $this->validate(['picture' => ['nullable', 'image', 'max:4096']]);
        if ($this->picture) {
            app(\App\Services\StorageQuota::class)->ensureRoom(auth()->user()->lab, $this->picture, 'picture');
        }

        $patient = $this->form->save();

        $this->storePicture($patient);

        try {
            $portal->syncIdentifiers($patient->fresh('user'));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($messages, $key) => ["form.{$key}" => $messages])->all()
            );
        }

        $audit->log($creating ? 'patient.created' : 'patient.updated', $patient, ($creating ? 'Client added: ' : 'Client updated: ').$patient->full_name);

        $this->selectedId = $patient->id;
        unset($this->selected, $this->patients, $this->referringDoctors);
        $this->dispatch('toast', message: $creating ? 'Client saved.' : 'Changes saved.');
    }

    public function delete(AuditLogger $audit, PortalAccountManager $portal): void
    {
        $patient = $this->selected;
        abort_unless($patient, 404);
        $this->authorize('delete', $patient);
        if ($this->keepsDemoWorking($patient)) {
            return;
        }

        $portal->revoke($patient);
        if ($patient->picture_path) {
            \App\Support\LabFiles::disk()->delete($patient->picture_path);
        }

        $audit->log('patient.deleted', $patient, 'Client deleted: '.$patient->full_name, ['person_id' => $patient->person_id]);
        $patient->delete();

        $this->newClient();
        unset($this->patients);
        $this->dispatch('toast', message: 'Client deleted.', type: 'secondary');
    }

    public function cancel(): void
    {
        $this->selected ? $this->select($this->selectedId) : $this->newClient();
    }

    public function clearPicture(): void
    {
        $this->picture = null;
        $this->removePicture = true;
    }

    public function openPortal(): void
    {
        abort_unless($this->selected, 404);
        $this->authorize('manageCredentials', $this->selected);

        $this->portalPassword = '';
        $this->resetValidation('portalPassword');
        $this->dispatch('open-modal', name: 'portal-credentials');
    }

    public function savePortalPassword(PortalAccountManager $portal): void
    {
        $patient = $this->selected;
        $this->authorize('manageCredentials', $patient);

        $this->validate(['portalPassword' => ['required', 'string', 'min:8', 'max:64']], [], ['portalPassword' => 'password']);

        try {
            $portal->setCredentials($patient, $this->portalPassword);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['portalPassword' => collect($e->errors())->flatten()->all()]);
        }

        unset($this->selected);
        $this->dispatch('close-modal', name: 'portal-credentials');
        $this->dispatch('toast', message: 'Portal login saved. Share the password with the client.');
    }

    public function revokePortal(PortalAccountManager $portal): void
    {
        $this->authorize('manageCredentials', $this->selected);
        if ($this->keepsDemoWorking($this->selected)) {
            return;
        }
        $portal->revoke($this->selected);

        unset($this->selected);
        $this->dispatch('close-modal', name: 'portal-credentials');
        $this->dispatch('toast', message: 'Portal access removed.', type: 'secondary');
    }

    /**
     * In the shared demo lab, the patient behind "Try the patient portal" must survive
     * visitors, or the customer demo breaks for everyone until the nightly reset.
     */
    private function keepsDemoWorking(Patient $patient): bool
    {
        if (! auth()->user()->lab?->is_demo || ! $patient->user?->is_demo) {
            return false;
        }

        $this->dispatch('toast', message: 'This client powers the patient-portal demo, so it can\'t be deleted or lose portal access here. Try another client.', type: 'warning');

        return true;
    }

    private function storePicture(Patient $patient): void
    {
        $disk = \App\Support\LabFiles::disk();

        if (($this->picture || $this->removePicture) && $patient->picture_path) {
            $disk->delete($patient->picture_path);
            $patient->update(['picture_path' => null]);
        }

        if ($this->picture) {
            $path = $this->picture->storeAs(
                "labs/{$patient->lab_id}/patients",
                $patient->id.'-'.Str::random(8).'.'.$this->picture->extension(), \App\Support\LabFiles::DISK);
            $patient->update(['picture_path' => $path]);
        }

        app(\App\Services\StorageQuota::class)->forget($patient->lab_id);

        $this->reset('picture', 'removePicture');
    }

    private function ensureWithinPlanLimit(): void
    {
        $limit = auth()->user()->lab->plan?->max_patients;

        if ($limit !== null && Patient::count() >= $limit) {
            throw ValidationException::withMessages([
                'form.first_name' => "Your plan allows {$limit} clients. Ask the OtoCloud team to upgrade your plan.",
            ]);
        }
    }
}; ?>

@php
    $sortIcon = fn (string $field) => $sortField === $field ? ($sortDirection === 'asc' ? 'ri-arrow-up-s-fill' : 'ri-arrow-down-s-fill') : 'ri-arrow-up-down-line opacity-25';
    $current = $this->selected;
@endphp

<div x-data x-on:focus-first-name.window="$nextTick(() => document.getElementById('first_name')?.focus())">
    <x-page-header title="Clients & Journal" :breadcrumbs="['Workspace' => route('lab.dashboard'), 'Clients & Journal']" />

    <div class="card oto-clients mb-4">
        {{-- Toolbar (OtoAccess: Find, New Client, Save, Delete/Cancel) --}}
        <div class="card-header d-flex flex-wrap align-items-center gap-2 py-3">
            <div class="btn-group" role="toolbar" aria-label="Client actions">
                <button type="button" class="btn btn-light" title="Find client" data-bs-toggle="tooltip"
                        x-on:click="document.getElementById('client-search').focus()">
                    <i class="ri-search-line"></i><span class="d-none d-md-inline ms-1">Find</span>
                </button>
                <button type="button" class="btn btn-light" wire:click="newClient" title="New client" data-bs-toggle="tooltip">
                    <i class="ri-user-add-line"></i><span class="d-none d-md-inline ms-1">New client</span>
                </button>
                <button type="button" class="btn btn-light" wire:click="save" wire:loading.attr="disabled" wire:target="save,picture" title="Save" data-bs-toggle="tooltip">
                    <i class="ri-save-3-line"></i><span class="d-none d-md-inline ms-1">Save</span>
                </button>
                @if ($current)
                    <button type="button" class="btn btn-light text-danger" title="Delete client" data-bs-toggle="tooltip"
                            x-on:click="otoConfirm(@js('Delete '.$current->full_name.'?'), 'All sessions, audiograms, tympanograms and journal entries for this client will be deleted.', 'Delete client').then(ok => ok && $wire.delete())">
                        <i class="ri-delete-bin-line"></i><span class="d-none d-md-inline ms-1">Delete</span>
                    </button>
                @endif
                <button type="button" class="btn btn-light" wire:click="cancel" title="Discard changes" data-bs-toggle="tooltip">
                    <i class="ri-close-line"></i><span class="d-none d-md-inline ms-1">Cancel</span>
                </button>
            </div>

            <div class="ms-auto d-flex flex-wrap gap-2">
                @if ($current)
                    <button type="button" class="btn btn-outline-secondary" wire:click="openPortal">
                        <i class="ri-key-2-line me-1"></i>Portal login
                        @if ($current->user)
                            <span class="badge bg-success ms-1">On</span>
                        @endif
                    </button>
                    @if (Route::has('lab.suite'))
                        <a href="{{ route('lab.suite', ['patient' => $current, 'test' => 'aud']) }}" wire:navigate class="btn btn-primary">
                            <i class="ri-pulse-line me-1"></i>Open Diagnostic Suite
                        </a>
                    @endif
                @endif
            </div>
        </div>

        <div class="card-body pt-0">
            <ul class="nav nav-tabs mb-4" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" role="tab" @class(['nav-link', 'active' => $tab === 'clients']) wire:click="$set('tab', 'clients')">
                        <i class="ri-contacts-book-2-line me-1"></i>Clients
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" role="tab" @class(['nav-link', 'active' => $tab === 'journal']) wire:click="$set('tab', 'journal')" @disabled(! $current)>
                        <i class="ri-book-2-line me-1"></i>Journal
                    </button>
                </li>
                @if ($current)
                    <li class="nav-item ms-auto d-flex align-items-center text-muted fs-13">
                        <span class="fw-semibold text-body me-1">{{ $current->full_name }}</span> · {{ $current->person_id }}
                    </li>
                @endif
            </ul>

            @if ($tab === 'journal' && $current)
                <livewire:lab.client-journal :patient="$current" :key="'journal-'.$current->id" />
            @else
                <form wire:submit="save" novalidate>
                    <div class="row g-5">
                        {{-- Column 1: identity & contact --}}
                        <div class="col-xl-4">
                            @foreach ([
                                ['first_name', 'First name', true, 'text'],
                                ['last_name', 'Last name', true, 'text'],
                                ['initials', 'Initials', false, 'text'],
                                ['person_id', 'Person ID', true, 'text'],
                            ] as [$field, $label, $required, $type])
                                <div class="row mb-3 align-items-center" wire:key="field-{{ $field }}">
                                    <label for="{{ $field }}" class="col-sm-4 col-form-label text-sm-end py-0">{{ $label }}@if ($required)<span class="text-danger ms-1">*</span>@endif</label>
                                    <div class="col-sm-8">
                                        <input type="{{ $type }}" id="{{ $field }}" wire:model="form.{{ $field }}" class="form-control @error('form.'.$field) is-invalid @enderror">
                                        @error('form.'.$field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            @endforeach

                            <div class="row mb-3 align-items-center">
                                <label for="birth_date" class="col-sm-4 col-form-label text-sm-end py-0">Birth date<span class="text-danger ms-1">*</span></label>
                                <div class="col-sm-8">
                                    <x-date-picker model="form.birth_date" id="birth_date" :max-date="now()->format('Y-m-d')" wire:key="dp-birth-{{ $selectedId ?? 'new' }}" />
                                    @error('form.birth_date') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="row mb-3 align-items-center">
                                <label for="gender" class="col-sm-4 col-form-label text-sm-end py-0">Gender<span class="text-danger ms-1">*</span></label>
                                <div class="col-sm-8">
                                    <select id="gender" wire:model="form.gender" class="form-select @error('form.gender') is-invalid @enderror">
                                        <option value="">Select…</option>
                                        @foreach (\App\Enums\Gender::cases() as $gender)
                                            <option value="{{ $gender->value }}" wire:key="gender-{{ $gender->value }}">{{ $gender->label() }}</option>
                                        @endforeach
                                    </select>
                                    @error('form.gender') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            @foreach ([
                                ['phone', 'Phone', '062-2881234'],
                                ['mobile', 'Mobile', '0300-1234567'],
                                ['fax', 'Fax', ''],
                                ['email', 'Email', 'name@example.com'],
                                ['cnic', 'CNIC', '31202-1234567-8'],
                            ] as [$field, $label, $placeholder])
                                <div class="row mb-3 align-items-center" wire:key="field-{{ $field }}">
                                    <label for="{{ $field }}" class="col-sm-4 col-form-label text-sm-end py-0">{{ $label }}</label>
                                    <div class="col-sm-8">
                                        <input type="{{ $field === 'email' ? 'email' : 'text' }}" id="{{ $field }}" wire:model="form.{{ $field }}" placeholder="{{ $placeholder }}"
                                               class="form-control @error('form.'.$field) is-invalid @enderror">
                                        @error('form.'.$field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            @endforeach
                            <p class="fs-12 text-muted text-sm-end mb-0">Email, mobile and CNIC are the client's portal sign-in options.</p>
                        </div>

                        {{-- Column 2: picture & address --}}
                        <div class="col-xl-4">
                            <div class="row mb-4 align-items-center">
                                <span class="col-sm-4 col-form-label text-sm-end py-0">Picture</span>
                                <div class="col-sm-8 d-flex align-items-center gap-3">
                                    <div class="oto-client-picture border rounded-3 bg-body-tertiary d-grid place-items-center overflow-hidden">
                                        @if ($picture && ! $errors->has('picture'))
                                            <img src="{{ $picture->temporaryUrl() }}" alt="New picture" class="w-100 h-100 object-fit-cover">
                                        @elseif ($current?->picture_path && ! $removePicture)
                                            <img src="{{ $current->pictureUrl() }}" alt="{{ $current->full_name }}" class="w-100 h-100 object-fit-cover">
                                        @else
                                            <i class="ri-user-smile-line fs-1 text-muted"></i>
                                        @endif
                                    </div>
                                    <div class="d-flex flex-column gap-2">
                                        <label class="btn btn-sm btn-light mb-0" title="Choose picture">
                                            <i class="ri-folder-open-line"></i>
                                            <input type="file" class="d-none" accept="image/*" wire:model="picture">
                                        </label>
                                        <button type="button" class="btn btn-sm btn-light" wire:click="clearPicture" title="Remove picture">
                                            <i class="ri-delete-bin-line"></i>
                                        </button>
                                    </div>
                                    <div wire:loading wire:target="picture" class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                </div>
                                @error('picture') <div class="col-sm-8 offset-sm-4 text-danger fs-12 mt-1" role="alert">{{ $message }}</div> @enderror
                            </div>

                            @foreach ([['address', 'Address'], ['address2', 'Address2'], ['zipcode', 'Zipcode'], ['city', 'City']] as [$field, $label])
                                <div class="row mb-3 align-items-center" wire:key="field-{{ $field }}">
                                    <label for="{{ $field }}" class="col-sm-4 col-form-label text-sm-end py-0">{{ $label }}</label>
                                    <div class="col-sm-8">
                                        <input type="text" id="{{ $field }}" wire:model="form.{{ $field }}" class="form-control @error('form.'.$field) is-invalid @enderror">
                                        @error('form.'.$field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            @endforeach

                            <div class="row mb-3 align-items-center">
                                <label for="country" class="col-sm-4 col-form-label text-sm-end py-0">Country</label>
                                <div class="col-sm-8">
                                    <select id="country" wire:model="form.country" class="form-select @error('form.country') is-invalid @enderror">
                                        <option value="">Select…</option>
                                        @foreach (ClientOptions::COUNTRIES as $country)
                                            <option value="{{ $country }}" wire:key="country-{{ $loop->index }}">{{ $country }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            @foreach ([['state', 'State'], ['county', 'County']] as [$field, $label])
                                <div class="row mb-3 align-items-center" wire:key="field-{{ $field }}">
                                    <label for="{{ $field }}" class="col-sm-4 col-form-label text-sm-end py-0">{{ $label }}</label>
                                    <div class="col-sm-8">
                                        <input type="text" id="{{ $field }}" wire:model="form.{{ $field }}" class="form-control">
                                    </div>
                                </div>
                            @endforeach

                            <div class="row">
                                <div class="col-sm-8 offset-sm-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="with_schedule_today" wire:model="form.with_schedule_today">
                                        <label class="form-check-label" for="with_schedule_today">With schedule today</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Column 3: instrument & categories --}}
                        <div class="col-xl-4">
                            <h6 class="fw-semibold mb-2">Select Instrument</h6>
                            <div class="oto-instrument-box rounded-3 border p-3 mb-5">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-warning text-dark">DS</span>
                                    <span class="fw-medium">Diagnostic Suite</span>
                                </div>
                                <p class="fs-12 text-muted mb-0 mt-2">AUD, IMP and extended tests are entered manually — no device connection needed.</p>
                            </div>

                            <h6 class="fw-semibold mb-2"><label for="referred-by" class="mb-0">Referred by</label></h6>
                            <div class="mb-5">
                                <x-doctor-picker :options="$this->doctorOptions" model="form.referring_doctor_id" id="referred-by"
                                                 :error="$errors->first('form.referring_doctor_id')" wire:key="doctor-picker-{{ $selectedId ?? 'new' }}" />
                            </div>

                            <h6 class="fw-semibold mb-3">Categories</h6>
                            @foreach ([['category_1', 'Category 1'], ['category_2', 'Category 2']] as [$field, $label])
                                <div class="mb-3" wire:key="field-{{ $field }}">
                                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                                    <select id="{{ $field }}" wire:model="form.{{ $field }}" class="form-select @error('form.'.$field) is-invalid @enderror">
                                        <option value="">—</option>
                                        @foreach ($this->categories as $category)
                                            <option value="{{ $category }}" wire:key="{{ $field }}-{{ $loop->index }}">{{ $category }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach

                            @if ($current)
                                <div class="border-top pt-4 mt-4 fs-13 text-muted">
                                    <div>Added {{ $current->created_at->format('d M Y') }}</div>
                                    <div>Age {{ $current->age() }} · {{ $current->gender->label() }}</div>
                                </div>
                            @endif
                        </div>
                    </div>
                    <button type="submit" class="d-none" aria-hidden="true"></button>
                </form>
            @endif
        </div>
    </div>

    {{-- Client directory (OtoAccess grid) --}}
    <div class="card mb-0">
        <div class="card-header d-flex flex-wrap align-items-center gap-3">
            <h5 class="card-title mb-0 flex-grow-1">Client list</h5>
            @if ($this->referringDoctors->isNotEmpty() || $doctorFilter !== '')
                <select wire:model.live="doctorFilter" class="form-select" style="max-width: 240px" aria-label="Filter by referring doctor">
                    <option value="">All referrers</option>
                    @foreach ($this->referringDoctors as $doctor)
                        <option value="{{ $doctor->id }}" wire:key="filter-doctor-{{ $doctor->id }}">{{ $doctor->name }}{{ $doctor->archived_at ? ' (archived)' : '' }}</option>
                    @endforeach
                </select>
            @endif
            <div class="form-icon" style="min-width: 280px">
                <input type="search" id="client-search" aria-label="Search clients" wire:model.live.debounce.300ms="search" class="form-control form-control-icon"
                       placeholder="Search name, Person ID, mobile, CNIC…">
                <i class="ri-search-2-line text-muted"></i>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 oto-client-grid">
                <thead class="bg-body-tertiary">
                    <tr>
                        @foreach (['person_id' => 'Person ID', 'first_name' => 'First name', 'last_name' => 'Last name', 'phone' => 'Telephone', 'mobile' => 'Mobile', 'city' => 'City'] as $field => $label)
                            <th scope="col" wire:key="th-{{ $field }}">
                                <button type="button" class="btn btn-link p-0 text-body fw-semibold text-decoration-none" wire:click="sortBy('{{ $field }}')">
                                    {{ $label }} <i class="{{ $sortIcon($field) }}"></i>
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->patients as $patient)
                        <tr wire:key="client-row-{{ $patient->id }}" wire:click="select({{ $patient->id }})" role="button"
                            @class(['table-active' => $patient->id === $selectedId])>
                            <td class="fw-medium">{{ $patient->person_id }}</td>
                            <td>{{ $patient->first_name }}</td>
                            <td>{{ $patient->last_name }}</td>
                            <td>{{ $patient->phone_display }}</td>
                            <td>{{ $patient->mobile_display }}</td>
                            <td>{{ $patient->city }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">{{ $search !== '' || $doctorFilter !== '' ? 'No clients match your search.' : 'No clients yet — click New client.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->patients->hasPages())
            <div class="card-footer">{{ $this->patients->links() }}</div>
        @endif
    </div>

    {{-- Customer portal credentials --}}
    <x-modal name="portal-credentials" title="Customer portal login">
        @if ($current)
            <div class="modal-body">
                <p class="mb-3">
                    <span class="fw-semibold">{{ $current->full_name }}</span> can sign in at
                    <span class="text-primary text-break">{{ route('shop.login') }}</span> with any of:
                </p>
                <ul class="list-group mb-4">
                    @foreach (['Email' => $current->email, 'Mobile' => $current->mobile_display, 'CNIC' => $current->cnic_display] as $label => $value)
                        <li class="list-group-item d-flex justify-content-between" wire:key="portal-id-{{ $label }}">
                            <span class="text-muted">{{ $label }}</span>
                            <span @class(['fw-medium' => $value, 'text-muted fst-italic' => ! $value])>{{ $value ?: 'not set' }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="alert {{ $current->user ? 'alert-success' : 'alert-secondary' }} py-2 fs-13">
                    {{ $current->user ? 'Portal access is on. Setting a new password replaces the old one.' : 'No portal login yet.' }}
                </div>
                <label for="portal-password" class="form-label">{{ $current->user ? 'New password' : 'Password' }}</label>
                <div class="input-group has-validation" x-data>
                    <input type="text" id="portal-password" wire:model="portalPassword" autocomplete="new-password"
                           class="form-control font-monospace @error('portalPassword') is-invalid @enderror" placeholder="At least 8 characters">
                    <button type="button" class="btn btn-light" title="Generate"
                            x-on:click="$wire.set('portalPassword', Array.from(crypto.getRandomValues(new Uint8Array(10)), b => 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'[b % 56]).join(''))">
                        <i class="ri-magic-line"></i>
                    </button>
                    @error('portalPassword') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <p class="form-text">Give this password to the client; it isn't shown again.</p>
            </div>
            <div class="modal-footer">
                @if ($current->user)
                    <button type="button" class="btn btn-outline-danger me-auto"
                            x-on:click="otoConfirm('Remove portal access?', 'The client will no longer be able to sign in.', 'Remove').then(ok => ok && $wire.revokePortal())">
                        Remove access
                    </button>
                @endif
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'portal-credentials' })">Close</button>
                <button type="button" class="btn btn-primary" wire:click="savePortalPassword" wire:loading.attr="disabled">Save login</button>
            </div>
        @endif
    </x-modal>
</div>
