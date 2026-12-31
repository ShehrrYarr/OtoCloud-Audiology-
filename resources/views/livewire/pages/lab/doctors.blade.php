<?php

use App\Livewire\Forms\DoctorForm;
use App\Models\Doctor;
use App\Services\AuditLogger;
use App\Support\DoctorNames;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Lab settings › Referring doctors: the lab's own list, picked from on the client form.
 * Doctors who referred clients are archived instead of deleted.
 */
new #[Layout('layouts.app')] #[Title('Referring doctors')] class extends Component {
    use WithPagination;

    protected string $paginationTheme = 'bootstrap';

    public DoctorForm $form;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $archived = false;

    #[Url(except: 'name')]
    public string $sort = 'name';

    /** Similar existing doctors found when saving; saving again with them shown adds anyway. */
    public array $similar = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Doctor::class);
    }

    #[Computed]
    public function doctors()
    {
        return Doctor::query()
            ->withCount('patients')
            ->when($this->archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->active())
            ->when(trim($this->search) !== '', fn ($q) => $q->search($this->search))
            ->when($this->sort === 'referrals', fn ($q) => $q->orderByDesc('patients_count'))
            ->orderBy('search_key')
            ->paginate(15);
    }

    #[Computed]
    public function archivedCount(): int
    {
        return Doctor::whereNotNull('archived_at')->count();
    }

    /** A changed name is checked for similar doctors again. */
    public function updated(string $property): void
    {
        if ($property === 'form.name') {
            $this->similar = [];
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedArchived(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $sort): void
    {
        abort_unless(in_array($sort, ['name', 'referrals'], true), 400);
        $this->sort = $sort;
    }

    public function create(): void
    {
        $this->authorize('create', Doctor::class);
        $this->form->startNew();
        $this->similar = [];
        $this->dispatch('open-modal', name: 'doctor-form');
    }

    public function edit(int $id): void
    {
        $doctor = Doctor::findOrFail($id);
        $this->authorize('update', $doctor);
        $this->form->load($doctor);
        $this->similar = [];
        $this->dispatch('open-modal', name: 'doctor-form');
    }

    public function save(AuditLogger $audit): void
    {
        $doctor = $this->form->doctor;
        $doctor ? $this->authorize('update', $doctor) : $this->authorize('create', Doctor::class);
        $this->form->validate();

        // A new name that looks like an existing doctor: show them once, then save on "Add anyway".
        $nameChanged = ! $doctor || DoctorNames::key($doctor->name) !== DoctorNames::key($this->form->name);
        if ($nameChanged && $this->similar === []) {
            $this->similar = DoctorNames::similar($this->form->name, $doctor?->id)
                ->map(fn (Doctor $d) => ['id' => $d->id, 'name' => $d->name, 'details' => $d->details, 'archived' => $d->isArchived()])
                ->all();
            if ($this->similar !== []) {
                return;
            }
        }

        $saved = $this->form->save();
        $audit->log($doctor ? 'doctor.updated' : 'doctor.created', $saved, ($doctor ? 'Doctor updated: ' : 'Doctor added: ').$saved->name);

        $this->similar = [];
        unset($this->doctors);
        $this->dispatch('close-modal', name: 'doctor-form');
        $this->dispatch('toast', message: $doctor ? 'Doctor updated.' : 'Doctor added.');
    }

    /** From the "similar doctor" warning: edit that one instead of adding a duplicate. */
    public function openSimilar(int $id): void
    {
        $doctor = Doctor::findOrFail($id);
        $this->authorize('update', $doctor);
        $this->form->load($doctor);
        $this->similar = [];
    }

    public function archive(int $id, AuditLogger $audit): void
    {
        $doctor = Doctor::findOrFail($id);
        $this->authorize('update', $doctor);
        $doctor->update(['archived_at' => now()]);
        $audit->log('doctor.archived', $doctor, 'Doctor archived: '.$doctor->name);

        unset($this->doctors, $this->archivedCount);
        $this->dispatch('toast', message: "{$doctor->name} archived. Their clients keep the referral.", type: 'secondary');
    }

    public function restore(int $id, AuditLogger $audit): void
    {
        $doctor = Doctor::findOrFail($id);
        $this->authorize('update', $doctor);
        $doctor->update(['archived_at' => null]);
        $audit->log('doctor.restored', $doctor, 'Doctor restored: '.$doctor->name);

        unset($this->doctors, $this->archivedCount);
        $this->dispatch('toast', message: "{$doctor->name} is back in the list.");
    }

    /** Deletes a doctor with no referred clients; one with clients is archived instead. */
    public function delete(int $id, AuditLogger $audit): void
    {
        $doctor = Doctor::withCount('patients')->findOrFail($id);
        $this->authorize('delete', $doctor);

        if ($doctor->patients_count > 0) {
            $this->archive($id, $audit);

            return;
        }

        $audit->log('doctor.deleted', null, 'Doctor deleted: '.$doctor->name, ['doctor_id' => $doctor->id]);
        $doctor->delete();

        unset($this->doctors, $this->archivedCount);
        $this->dispatch('toast', message: "{$doctor->name} deleted.", type: 'secondary');
    }
}; ?>

<div>
    <x-page-header title="Lab settings" subtitle="The doctors who refer clients to your lab." />
    <x-settings-tabs active="lab.doctors" />

    <div class="card mb-0">
        <div class="card-header d-flex flex-wrap align-items-center gap-3">
            <div class="form-icon flex-grow-1" style="max-width: 360px">
                <input type="search" aria-label="Search doctors" wire:model.live.debounce.300ms="search" class="form-control form-control-icon"
                       placeholder="Search name, hospital or specialty…">
                <i class="ri-search-2-line text-muted" aria-hidden="true"></i>
            </div>
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" id="show-archived" wire:model.live="archived">
                <label class="form-check-label" for="show-archived">Archived ({{ $this->archivedCount }})</label>
            </div>
            <button type="button" class="btn btn-primary ms-auto" wire:click="create">
                <i class="ri-user-add-line me-1" aria-hidden="true"></i>Add doctor
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-body-tertiary">
                    <tr>
                        <th scope="col">
                            <button type="button" class="btn btn-link p-0 text-body fw-semibold text-decoration-none" wire:click="sortBy('name')">
                                Doctor <i class="{{ $sort === 'name' ? 'ri-arrow-up-s-fill' : 'ri-arrow-up-down-line opacity-25' }}" aria-hidden="true"></i>
                            </button>
                        </th>
                        <th scope="col">Hospital / clinic</th>
                        <th scope="col">Contact</th>
                        <th scope="col" class="text-end">
                            <button type="button" class="btn btn-link p-0 text-body fw-semibold text-decoration-none" wire:click="sortBy('referrals')">
                                Referred clients <i class="{{ $sort === 'referrals' ? 'ri-arrow-down-s-fill' : 'ri-arrow-up-down-line opacity-25' }}" aria-hidden="true"></i>
                            </button>
                        </th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->doctors as $doctor)
                        <tr wire:key="doctor-{{ $doctor->id }}">
                            <td>
                                <div class="fw-medium">{{ $doctor->name }}
                                    @if ($doctor->isArchived())<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Archived</span>@endif
                                </div>
                                <div class="fs-12 text-muted">{{ $doctor->specialty ?? '—' }}</div>
                            </td>
                            <td>
                                <div>{{ $doctor->hospital ?? '—' }}</div>
                                <div class="fs-12 text-muted">{{ $doctor->city }}</div>
                            </td>
                            <td class="fs-13">
                                <div>{{ $doctor->phone_display ?? '—' }}</div>
                                @if ($doctor->email)<div class="text-muted text-break">{{ $doctor->email }}</div>@endif
                            </td>
                            <td class="text-end">
                                @if ($doctor->patients_count)
                                    <a href="{{ route('lab.clients', ['doctor' => $doctor->id]) }}" wire:navigate class="fw-semibold"
                                       aria-label="{{ $doctor->patients_count }} {{ Str::plural('client', $doctor->patients_count) }} referred by {{ $doctor->name }}">{{ $doctor->patients_count }}</a>
                                @else
                                    <span class="text-muted">0</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-light" wire:click="edit({{ $doctor->id }})" aria-label="Edit {{ $doctor->name }}">
                                    <i class="ri-pencil-line" aria-hidden="true"></i>
                                </button>
                                @if ($doctor->isArchived())
                                    <button type="button" class="btn btn-sm btn-light" wire:click="restore({{ $doctor->id }})" aria-label="Restore {{ $doctor->name }}">
                                        <i class="ri-inbox-unarchive-line me-1" aria-hidden="true"></i>Restore
                                    </button>
                                @elseif ($doctor->patients_count)
                                    <button type="button" class="btn btn-sm btn-light text-danger" aria-label="Archive {{ $doctor->name }}"
                                            x-on:click="otoConfirm(@js('Archive '.$doctor->name.'?'), @js('They referred '.$doctor->patients_count.' '.Str::plural('client', $doctor->patients_count).', so they are archived instead of deleted: hidden from the Referred by list, but kept on those clients and their reports. You can restore them later.'), 'Archive').then(ok => ok && $wire.delete({{ $doctor->id }}))">
                                        <i class="ri-archive-line" aria-hidden="true"></i>
                                    </button>
                                @else
                                    <button type="button" class="btn btn-sm btn-light text-danger" aria-label="Delete {{ $doctor->name }}"
                                            x-on:click="otoConfirm(@js('Delete '.$doctor->name.'?'), 'No clients name this doctor as their referrer.', 'Delete').then(ok => ok && $wire.delete({{ $doctor->id }}))">
                                        <i class="ri-delete-bin-line" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">
                                @if ($search !== '') No doctors match your search.
                                @elseif ($archived) No archived doctors.
                                @else No referring doctors yet. Add them here, or straight from a client's "Referred by" field.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->doctors->hasPages())
            <div class="card-footer">{{ $this->doctors->links() }}</div>
        @endif
    </div>

    <x-modal name="doctor-form" :title="$form->doctor ? 'Edit doctor' : 'Add doctor'">
        <form wire:submit="save" novalidate>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="d-name">Name <span class="text-danger">*</span></label>
                        <input id="d-name" type="text" wire:model="form.name" class="form-control @error('form.name') is-invalid @enderror"
                               placeholder="Dr. Ahmed Khan" maxlength="120" autocomplete="off">
                        @error('form.name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    @if ($similar)
                        <div class="col-12">
                            <div class="alert alert-warning mb-0" role="alert">
                                <div class="fw-semibold mb-2"><i class="ri-error-warning-line me-1" aria-hidden="true"></i>A similar doctor is already in your list</div>
                                <ul class="list-unstyled mb-2">
                                    @foreach ($similar as $match)
                                        <li class="d-flex align-items-center gap-2 py-1" wire:key="similar-{{ $match['id'] }}">
                                            <div class="flex-grow-1 min-w-0">
                                                <span class="fw-medium">{{ $match['name'] }}</span>
                                                @if ($match['archived'])<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Archived</span>@endif
                                                @if ($match['details'])<div class="fs-12">{{ $match['details'] }}</div>@endif
                                            </div>
                                            <button type="button" class="btn btn-sm btn-light flex-shrink-0" wire:click="openSimilar({{ $match['id'] }})">Edit this one</button>
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="fs-13">Is this a different doctor? Choose <strong>Add anyway</strong>.</div>
                            </div>
                        </div>
                    @endif

                    <div class="col-md-6">
                        <label class="form-label" for="d-specialty">Specialty</label>
                        <select id="d-specialty" wire:model.live="form.specialty" class="form-select">
                            <option value="">—</option>
                            @foreach (Doctor::SPECIALTIES as $specialty)
                                <option value="{{ $specialty }}" wire:key="sp-{{ $loop->index }}">{{ $specialty }}</option>
                            @endforeach
                            <option value="other">Other…</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        @if ($form->specialty === 'other')
                            <label class="form-label" for="d-specialty-other">Other specialty <span class="text-danger">*</span></label>
                            <input id="d-specialty-other" type="text" wire:model="form.specialty_other" maxlength="80"
                                   class="form-control @error('form.specialty_other') is-invalid @enderror" placeholder="e.g. Orthopaedic surgeon">
                            @error('form.specialty_other') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @endif
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="d-hospital">Hospital / clinic</label>
                        <input id="d-hospital" type="text" wire:model="form.hospital" maxlength="150" class="form-control @error('form.hospital') is-invalid @enderror"
                               placeholder="Bahawal Victoria Hospital">
                        @error('form.hospital') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="d-city">City</label>
                        <input id="d-city" type="text" wire:model="form.city" maxlength="100" class="form-control @error('form.city') is-invalid @enderror" placeholder="Bahawalpur">
                        @error('form.city') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="d-phone">Phone</label>
                        <input id="d-phone" type="tel" data-dashes="phone" wire:model="form.phone" class="form-control @error('form.phone') is-invalid @enderror" placeholder="0300-1234567">
                        @error('form.phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="d-email">Email</label>
                        <input id="d-email" type="email" wire:model="form.email" class="form-control @error('form.email') is-invalid @enderror" placeholder="name@hospital.pk">
                        @error('form.email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'doctor-form' })">Cancel</button>
                <button type="submit" class="btn btn-primary">{{ $similar ? 'Add anyway' : ($form->doctor ? 'Save changes' : 'Add doctor') }}</button>
            </div>
        </form>
    </x-modal>
</div>
