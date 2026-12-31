<?php

use App\Enums\AppointmentStatus;
use App\Enums\ServiceType;
use App\Models\Appointment;
use App\Models\Patient;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/* Appointments are created by the lab (no public booking). Customers see theirs in the portal. */
new #[Layout('layouts.app')] #[Title('Appointments')] class extends Component {
    use WithPagination;

    protected string $paginationTheme = 'bootstrap';

    #[Url(except: 'upcoming')]
    public string $view = 'upcoming';

    #[Url(except: '')]
    public string $status = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $editingId = null;

    public ?int $patient_id = null;

    public string $patientSearch = '';

    public string $service_type = 'full_audiometry';

    public ?string $scheduled_at = null;

    public int $duration_minutes = 30;

    public string $appointment_status = 'confirmed';

    public string $notes = '';

    #[Computed]
    public function appointments()
    {
        return Appointment::with('patient')
            ->when($this->view === 'upcoming', fn ($q) => $q->where('scheduled_at', '>=', ClinicClock::now()->startOfDay())->orderBy('scheduled_at'))
            ->when($this->view === 'past', fn ($q) => $q->where('scheduled_at', '<', ClinicClock::now()->startOfDay())->orderByDesc('scheduled_at'))
            ->when($this->view === 'all', fn ($q) => $q->orderByDesc('scheduled_at'))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('reference', 'like', '%'.trim($this->search).'%')
                ->orWhereHas('patient', fn ($p) => $p->where('first_name', 'like', '%'.trim($this->search).'%')
                    ->orWhere('last_name', 'like', '%'.trim($this->search).'%')
                    ->orWhere('person_id', 'like', '%'.trim($this->search).'%'))))
            ->paginate(15);
    }

    #[Computed]
    public function patientMatches()
    {
        $term = trim($this->patientSearch);
        if (mb_strlen($term) < 2) {
            return collect();
        }

        return Patient::where(fn ($q) => $q->where('first_name', 'like', "%{$term}%")
            ->orWhere('last_name', 'like', "%{$term}%")
            ->orWhere('person_id', 'like', "%{$term}%"))
            ->orderBy('first_name')->limit(8)->get();
    }

    #[Computed]
    public function chosenPatient(): ?Patient
    {
        return $this->patient_id ? Patient::find($this->patient_id) : null;
    }

    public function updating($property): void
    {
        if (in_array($property, ['view', 'status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function create(?int $patientId = null): void
    {
        $this->resetForm();
        $this->patient_id = $patientId;
        $this->scheduled_at = ClinicClock::now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i');
        $this->dispatch('open-modal', name: 'appointment');
    }

    public function edit(int $id): void
    {
        $appointment = Appointment::findOrFail($id);
        $this->resetForm();
        $this->editingId = $appointment->id;
        $this->patient_id = $appointment->patient_id;
        $this->service_type = $appointment->service_type->value;
        $this->scheduled_at = $appointment->scheduled_at->format('Y-m-d\TH:i');
        $this->duration_minutes = $appointment->duration_minutes;
        $this->appointment_status = $appointment->status->value;
        $this->notes = (string) $appointment->notes;
        $this->dispatch('open-modal', name: 'appointment');
    }

    public function choosePatient(int $id): void
    {
        $this->patient_id = Patient::findOrFail($id)->id;
        $this->patientSearch = '';
    }

    public function save(AuditLogger $audit): void
    {
        $data = $this->validate([
            'patient_id' => ['required', Rule::exists('patients', 'id')->where('lab_id', auth()->user()->lab_id)],
            'service_type' => ['required', Rule::enum(ServiceType::class)],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'appointment_status' => ['required', Rule::enum(AppointmentStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['patient_id' => 'client']);

        $appointment = $this->editingId ? Appointment::findOrFail($this->editingId) : new Appointment;
        $appointment->fill([
            'patient_id' => $data['patient_id'],
            'service_type' => $data['service_type'],
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => $data['duration_minutes'],
            'status' => $data['appointment_status'],
            'notes' => $data['notes'] ?: null,
        ])->save();

        $audit->log($this->editingId ? 'appointment.updated' : 'appointment.created', $appointment,
            "Appointment {$appointment->reference} for {$appointment->patient->full_name}");

        $this->dispatch('close-modal', name: 'appointment');
        $this->dispatch('toast', message: 'Appointment saved.');
        unset($this->appointments);
    }

    public function setStatus(int $id, string $status, AuditLogger $audit): void
    {
        $appointment = Appointment::findOrFail($id);
        $appointment->update(['status' => AppointmentStatus::from($status)]);
        $audit->log('appointment.status', $appointment, "Appointment {$appointment->reference} marked {$status}");
        unset($this->appointments);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $appointment = Appointment::findOrFail($id);
        $audit->log('appointment.deleted', $appointment, "Appointment {$appointment->reference} deleted");
        $appointment->delete();
        unset($this->appointments);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'patient_id', 'patientSearch', 'notes');
        $this->service_type = ServiceType::FullAudiometry->value;
        $this->duration_minutes = 30;
        $this->appointment_status = AppointmentStatus::Confirmed->value;
        $this->resetValidation();
    }
}; ?>

<div>
    <x-page-header title="Appointments" :breadcrumbs="['Workspace' => route('lab.dashboard'), 'Appointments']">
        <button type="button" class="btn btn-primary" wire:click="create"><i class="ri-add-line me-1"></i>New appointment</button>
    </x-page-header>

    <div class="card mb-0">
        <div class="card-header d-flex flex-wrap gap-3 align-items-center">
            <div class="btn-group" role="group" aria-label="Period">
                @foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All'] as $value => $label)
                    <button type="button" wire:key="view-{{ $value }}" wire:click="$set('view', '{{ $value }}')"
                            @class(['btn btn-sm', 'btn-primary' => $view === $value, 'btn-light' => $view !== $value])>{{ $label }}</button>
                @endforeach
            </div>
            <select wire:model.live="status" class="form-select form-select-sm w-auto" aria-label="Status">
                <option value="">All statuses</option>
                @foreach (AppointmentStatus::cases() as $case)
                    <option value="{{ $case->value }}" wire:key="st-{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
            </select>
            <div class="form-icon ms-auto" style="min-width: 240px">
                <input type="search" aria-label="Search appointments" wire:model.live.debounce.300ms="search" class="form-control form-control-sm form-control-icon" placeholder="Client or reference…">
                <i class="ri-search-2-line text-muted"></i>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-body-tertiary">
                    <tr><th>When</th><th>Client</th><th>Service</th><th>Reference</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($this->appointments as $appointment)
                        <tr wire:key="apt-{{ $appointment->id }}">
                            <td>
                                <div class="fw-medium">{{ $appointment->scheduled_at->format('D, d M Y') }}</div>
                                <div class="fs-12 text-muted">{{ $appointment->scheduled_at->format('g:i A') }} · {{ $appointment->duration_minutes }} min</div>
                            </td>
                            <td>
                                <a href="{{ route('lab.clients', ['client' => $appointment->patient_id]) }}" wire:navigate class="fw-medium">{{ $appointment->patient->full_name }}</a>
                                <div class="fs-12 text-muted">{{ $appointment->patient->person_id }}</div>
                            </td>
                            <td>{{ $appointment->service_type->label() }}</td>
                            <td class="font-monospace fs-13">{{ $appointment->reference }}</td>
                            <td>
                                <div class="dropdown">
                                    <button type="button" class="badge border-0 bg-{{ $appointment->status->badge() }}-subtle text-{{ $appointment->status->badge() }} dropdown-toggle" data-bs-toggle="dropdown">
                                        {{ $appointment->status->label() }}
                                    </button>
                                    <div class="dropdown-menu">
                                        @foreach (AppointmentStatus::cases() as $case)
                                            <button type="button" class="dropdown-item" wire:key="apt-{{ $appointment->id }}-{{ $case->value }}"
                                                    wire:click="setStatus({{ $appointment->id }}, '{{ $case->value }}')">{{ $case->label() }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-light" wire:click="edit({{ $appointment->id }})" title="Edit"><i class="ri-pencil-line"></i></button>
                                <button type="button" class="btn btn-sm btn-light text-danger" title="Delete"
                                        x-on:click="otoConfirm('Delete this appointment?', '', 'Delete').then(ok => ok && $wire.delete({{ $appointment->id }}))"><i class="ri-delete-bin-line"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">No appointments here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->appointments->hasPages())
            <div class="card-footer">{{ $this->appointments->links() }}</div>
        @endif
    </div>

    <x-modal name="appointment" :title="$editingId ? 'Edit appointment' : 'New appointment'">
        <form wire:submit="save" novalidate>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Client<span class="text-danger ms-1">*</span></label>
                    @if ($this->chosenPatient)
                        <div class="d-flex align-items-center justify-content-between border rounded-2 px-3 py-2">
                            <span><span class="fw-medium">{{ $this->chosenPatient->full_name }}</span> <span class="text-muted fs-12">{{ $this->chosenPatient->person_id }}</span></span>
                            <button type="button" class="btn btn-sm btn-link" wire:click="$set('patient_id', null)">Change</button>
                        </div>
                    @else
                        <input type="search" aria-label="Find a client by name or Person ID" wire:model.live.debounce.250ms="patientSearch" class="form-control @error('patient_id') is-invalid @enderror" placeholder="Type a name or Person ID…">
                        @error('patient_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @if ($this->patientMatches->isNotEmpty())
                            <div class="list-group mt-1">
                                @foreach ($this->patientMatches as $match)
                                    <button type="button" class="list-group-item list-group-item-action" wire:key="pm-{{ $match->id }}" wire:click="choosePatient({{ $match->id }})">
                                        {{ $match->full_name }} <span class="text-muted fs-12">{{ $match->person_id }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-7">
                        <label class="form-label" for="service_type">Service</label>
                        <select id="service_type" wire:model="service_type" class="form-select">
                            @foreach (ServiceType::cases() as $case)
                                <option value="{{ $case->value }}" wire:key="svc-{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="appointment_status">Status</label>
                        <select id="appointment_status" wire:model="appointment_status" class="form-select">
                            @foreach (AppointmentStatus::cases() as $case)
                                <option value="{{ $case->value }}" wire:key="ast-{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-7">
                        <label class="form-label" for="apt-scheduled-at">Date &amp; time<span class="text-danger ms-1">*</span></label>
                        <x-date-picker model="scheduled_at" id="apt-scheduled-at" :timepicker="true" wire:key="apt-dp-{{ $editingId ?? 'new' }}" />
                        @error('scheduled_at') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="duration_minutes">Duration (min)</label>
                        <input id="duration_minutes" type="number" min="5" step="5" wire:model="duration_minutes" class="form-control @error('duration_minutes') is-invalid @enderror">
                    </div>
                </div>
                <div>
                    <label class="form-label" for="apt-notes">Notes</label>
                    <textarea id="apt-notes" rows="3" wire:model="notes" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'appointment' })">Cancel</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Save</button>
            </div>
        </form>
    </x-modal>
</div>
