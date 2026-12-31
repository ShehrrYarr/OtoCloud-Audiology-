<?php

use App\Models\Doctor;
use App\Support\ClinicClock;
use App\Support\PatientVisits;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Patients seen, filtered by referring doctor, tests and dates. The dashboard's
 * monthly numbers open it for one month.
 */
new #[Layout('layouts.app')] #[Title('Patient list')] class extends Component {
    use WithPagination;

    protected string $paginationTheme = 'bootstrap';

    #[Url(except: '')]
    public string $doctor = '';

    #[Url(except: [])]
    public array $tests = [];

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public function mount(): void
    {
        // Opened from the menu: this month.
        if (! request()->hasAny(['from', 'to', 'doctor', 'tests'])) {
            $this->month(0);
        }
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    /** This month (0) or an earlier one. */
    public function month(int $back): void
    {
        $month = ClinicClock::now()->toImmutable()->startOfMonth()->subMonths(max(0, min(120, $back)));
        [$this->from, $this->to] = [$month->toDateString(), $month->endOfMonth()->toDateString()];
        $this->resetPage();
    }

    public function year(): void
    {
        [$this->from, $this->to] = [ClinicClock::now()->toImmutable()->startOfYear()->toDateString(), ClinicClock::now()->toImmutable()->endOfYear()->toDateString()];
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset('doctor', 'tests', 'from', 'to');
        $this->resetPage();
    }

    #[Computed]
    public function visits(): PatientVisits
    {
        return new PatientVisits($this->doctor, $this->tests, $this->from, $this->to);
    }

    #[Computed]
    public function patients()
    {
        return $this->visits->patients()->paginate(25);
    }

    #[Computed]
    public function doctors()
    {
        return Doctor::query()->orderByRaw('archived_at is not null')->orderBy('search_key')->get(['id', 'name', 'archived_at']);
    }
}; ?>

@php
    $patients = $this->patients;
    $done = $this->visits->testsDone($patients->getCollection());
    $query = array_filter(['doctor' => $doctor, 'tests' => $this->visits->tests, 'from' => $this->visits->from, 'to' => $this->visits->to]);
    $testNames = PatientVisits::tests();
@endphp

<div>
    <x-page-header title="Patient list" subtitle="Everyone who came for a test, each person counted once.">
        <a href="{{ route('lab.patient-list.print', $query) }}" target="_blank" class="btn btn-light"><i class="ri-printer-line me-1" aria-hidden="true"></i>Print list</a>
        <a href="{{ route('lab.patient-list.excel', $query) }}" class="btn btn-light" download><i class="ri-file-excel-2-line me-1" aria-hidden="true"></i>Download for Excel</a>
    </x-page-header>

    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-sm-6 col-xl-3">
                    <label class="form-label" for="pl-from">From</label>
                    <x-date-picker model="from" id="pl-from" wire:key="pl-from" live />
                </div>
                <div class="col-sm-6 col-xl-3">
                    <label class="form-label" for="pl-to">To</label>
                    <x-date-picker model="to" id="pl-to" wire:key="pl-to" live />
                </div>
                <div class="col-xl-6">
                    <label class="form-label" for="pl-doctor">Referring doctor</label>
                    <select id="pl-doctor" wire:model.live="doctor" class="form-select">
                        <option value="">All doctors</option>
                        <option value="{{ PatientVisits::NO_DOCTOR }}">Without a doctor</option>
                        @foreach ($this->doctors as $choice)
                            <option value="{{ $choice->id }}" wire:key="pl-doctor-{{ $choice->id }}">{{ $choice->name }}{{ $choice->archived_at ? ' (archived)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <fieldset>
                        <legend class="form-label fs-6 mb-2">Tests <span class="text-muted fw-normal fs-13">(patients who had any of the chosen ones)</span></legend>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($testNames as $key => $name)
                                <div wire:key="pl-test-{{ $key }}">
                                    <input type="checkbox" class="btn-check" id="pl-test-{{ $key }}" value="{{ $key }}" wire:model.live="tests" autocomplete="off">
                                    <label class="btn btn-sm btn-outline-primary" for="pl-test-{{ $key }}">{{ $name }}</label>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
                <div class="col-12 d-flex flex-wrap gap-2 border-top pt-3">
                    <button type="button" class="btn btn-sm btn-light" wire:click="month(0)">This month</button>
                    <button type="button" class="btn btn-sm btn-light" wire:click="month(1)">Last month</button>
                    <button type="button" class="btn btn-sm btn-light" wire:click="year">This year</button>
                    <button type="button" class="btn btn-sm btn-light" wire:click="clear">Clear filters</button>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card mb-0">
                <div class="card-header"><h5 class="card-title mb-0" role="status">{{ $patients->total() }} {{ Str::plural('patient', $patients->total()) }}</h5></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-body-tertiary">
                            <tr><th scope="col">Person ID</th><th scope="col">Name</th><th scope="col">Mobile</th><th scope="col">Referring doctor</th><th scope="col">Tests</th><th scope="col">Last visit</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($patients as $patient)
                                <tr wire:key="pl-row-{{ $patient->id }}">
                                    <td class="fw-medium">{{ $patient->person_id }}</td>
                                    <td>
                                        <a href="{{ route('lab.clients', ['client' => $patient->id]) }}" wire:navigate>{{ $patient->full_name }}</a>
                                        @if ($this->visits->isNew($patient)) <span class="badge bg-success-subtle text-success-emphasis ms-1">New</span> @endif
                                    </td>
                                    <td class="text-nowrap">{{ $patient->mobile_display ?? '—' }}</td>
                                    <td>{{ $patient->referringDoctor?->name ?? '—' }}</td>
                                    <td class="oto-cell-wrap">{{ implode(', ', $done[$patient->id] ?? []) ?: '—' }}</td>
                                    <td class="text-nowrap">{{ CarbonImmutable::parse($patient->last_visit)->format('d/m/Y') }}
                                        @if ($patient->visits > 1) <div class="fs-12 text-muted">{{ $patient->visits }} visits</div> @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-5">No patients match these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($patients->hasPages()) <div class="card-footer">{{ $patients->links() }}</div> @endif
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card mb-4">
                <div class="card-header"><h5 class="card-title mb-0">Patients per doctor</h5></div>
                <ul class="list-group list-group-flush overflow-auto" style="max-height: 340px" tabindex="0" aria-label="Patients per doctor">
                    @forelse ($this->visits->doctorTotals() as $row)
                        <li class="list-group-item d-flex justify-content-between gap-3" wire:key="pl-total-doctor-{{ $row->id ?? 'none' }}"><span>{{ $row->name }}</span><span class="fw-semibold">{{ $row->total }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">None</li>
                    @endforelse
                </ul>
            </div>
            <div class="card mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Tests done</h5></div>
                <ul class="list-group list-group-flush">
                    @forelse ($this->visits->testTotals() as $key => $total)
                        <li class="list-group-item d-flex justify-content-between gap-3" wire:key="pl-total-test-{{ $key }}"><span>{{ $testNames[$key] }}</span><span class="fw-semibold">{{ $total }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">None</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
