<?php

use App\Enums\JournalEntryType;
use App\Models\Patient;
use App\Models\PatientJournal;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/* Journal tab: chronological notes, counseling entries and session history for one client. */
new class extends Component {
    #[Locked]
    public int $patientId;

    public ?int $editingId = null;

    public string $entry_type = 'note';

    public string $title = '';

    public string $body = '';

    public ?string $recorded_at = null;

    public bool $visible_to_patient = false;

    public string $filter = 'all';

    public function mount(Patient $patient): void
    {
        $this->authorize('update', $patient);
        $this->patientId = $patient->id;
        $this->resetEntry();
    }

    #[Computed]
    public function patient(): Patient
    {
        return Patient::findOrFail($this->patientId);
    }

    /** Journal entries and diagnostic sessions merged into one timeline (newest first). */
    #[Computed]
    public function timeline(): Collection
    {
        $entries = $this->patient->journals()->with('author')
            ->when($this->filter !== 'all' && $this->filter !== 'sessions', fn ($q) => $q->where('entry_type', $this->filter))
            ->get()
            ->map(fn (PatientJournal $j) => ['kind' => 'journal', 'at' => $j->recorded_at, 'model' => $j]);

        $sessions = in_array($this->filter, ['all', 'sessions'], true)
            ? $this->patient->audiologySessions()->withCount('audiogramPoints', 'tympanometryRecords')->get()
                ->map(fn ($s) => ['kind' => 'session', 'at' => $s->session_datetime, 'model' => $s])
            : collect();

        return ($this->filter === 'sessions' ? $sessions : $entries->concat($sessions))
            ->sortByDesc('at')->values();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize('update', $this->patient);

        $data = $this->validate([
            'entry_type' => ['required', Rule::enum(JournalEntryType::class)],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:10000'],
            'recorded_at' => ['required', 'date'],
            'visible_to_patient' => ['boolean'],
        ]);

        $entry = $this->editingId
            ? $this->patient->journals()->findOrFail($this->editingId)
            : new PatientJournal(['patient_id' => $this->patientId, 'author_user_id' => auth()->id()]);

        $entry->fill($data)->save();
        $audit->log($this->editingId ? 'journal.updated' : 'journal.created', $entry, 'Journal: '.$entry->title);

        $this->resetEntry();
        unset($this->timeline);
        $this->dispatch('toast', message: 'Journal entry saved.');
    }

    public function edit(int $id): void
    {
        $entry = $this->patient->journals()->findOrFail($id);

        $this->editingId = $entry->id;
        $this->entry_type = $entry->entry_type->value;
        $this->title = $entry->title;
        $this->body = (string) $entry->body;
        $this->recorded_at = $entry->recorded_at->format('Y-m-d\TH:i');
        $this->visible_to_patient = $entry->visible_to_patient;
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize('update', $this->patient);
        $entry = $this->patient->journals()->findOrFail($id);
        $audit->log('journal.deleted', $entry, 'Journal entry deleted: '.$entry->title);
        $entry->delete();

        if ($this->editingId === $id) {
            $this->resetEntry();
        }
        unset($this->timeline);
    }

    public function resetEntry(): void
    {
        $this->reset('editingId', 'title', 'body', 'visible_to_patient');
        $this->entry_type = JournalEntryType::Note->value;
        $this->recorded_at = ClinicClock::now()->format('Y-m-d\TH:i');
        $this->resetValidation();
    }
}; ?>

<div class="row g-5">
    <div class="col-xl-4 order-xl-2">
        <div class="border rounded-3 p-4 bg-body-tertiary">
            <h6 class="fw-semibold mb-4">{{ $editingId ? 'Edit entry' : 'New journal entry' }}</h6>
            <form wire:submit="save" novalidate>
                <div class="mb-3">
                    <label class="form-label" for="entry_type">Type</label>
                    <select id="entry_type" wire:model="entry_type" class="form-select">
                        @foreach (JournalEntryType::cases() as $type)
                            <option value="{{ $type->value }}" wire:key="jt-{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="journal-title">Title<span class="text-danger ms-1">*</span></label>
                    <input id="journal-title" type="text" wire:model="title" class="form-control @error('title') is-invalid @enderror">
                    @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="journal-body">Notes</label>
                    <textarea id="journal-body" rows="5" wire:model="body" class="form-control @error('body') is-invalid @enderror"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="journal-recorded-at">Date &amp; time</label>
                    <x-date-picker model="recorded_at" id="journal-recorded-at" :timepicker="true" wire:key="journal-dp-{{ $editingId ?? 'new' }}" />
                    @error('recorded_at') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="visible_to_patient" wire:model="visible_to_patient">
                    <label class="form-check-label" for="visible_to_patient">Show in the client's portal</label>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $editingId ? 'Update' : 'Add entry' }}</button>
                    @if ($editingId)
                        <button type="button" class="btn btn-light" wire:click="resetEntry">Cancel</button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="col-xl-8 order-xl-1">
        <div class="d-flex flex-wrap gap-2 mb-4" role="group" aria-label="Filter journal">
            @foreach (['all' => 'Everything', 'sessions' => 'Sessions'] + collect(JournalEntryType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all() as $value => $label)
                <button type="button" wire:key="jf-{{ $value }}" wire:click="$set('filter', '{{ $value }}')"
                        @class(['btn btn-sm rounded-pill', 'btn-primary' => $filter === $value, 'btn-light' => $filter !== $value])>{{ $label }}</button>
            @endforeach
        </div>

        <ul class="list-unstyled mb-0 oto-timeline">
            @forelse ($this->timeline as $item)
                @if ($item['kind'] === 'session')
                    @php($session = $item['model'])
                    <li class="d-flex gap-3 pb-4" wire:key="tl-session-{{ $session->id }}">
                        <span class="avatar avatar-sm avatar-title rounded-circle bg-danger-subtle text-danger flex-shrink-0"><i class="ri-pulse-line"></i></span>
                        <div class="flex-grow-1 border-bottom pb-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <span class="fw-semibold">{{ $session->protocol_name }} session</span>
                                <span class="fs-12 text-muted">{{ $session->session_datetime->format('d M Y · g:i A') }}</span>
                            </div>
                            <div class="fs-13 text-muted mt-1">
                                Examiner {{ $session->examiner_name ?? '—' }} ·
                                {{ $session->audiogram_points_count }} audiogram points ·
                                {{ $session->tympanometry_records_count }} tympanograms
                            </div>
                            @if ($session->diagnosis)
                                <p class="mb-0 mt-2">{{ $session->diagnosis }}</p>
                            @endif
                            @if (Route::has('lab.suite'))
                                <a href="{{ route('lab.suite', ['patient' => $this->patientId, 'test' => 'aud', 'session' => $session->id]) }}" wire:navigate class="btn btn-sm btn-link px-0">Open session</a>
                            @endif
                        </div>
                    </li>
                @else
                    @php($entry = $item['model'])
                    <li class="d-flex gap-3 pb-4" wire:key="tl-journal-{{ $entry->id }}">
                        <span @class([
                            'avatar avatar-sm avatar-title rounded-circle flex-shrink-0',
                            'bg-primary-subtle text-primary' => $entry->entry_type === JournalEntryType::Note,
                            'bg-success-subtle text-success' => $entry->entry_type === JournalEntryType::Counseling,
                            'bg-warning-subtle text-warning' => $entry->entry_type === JournalEntryType::FollowUp,
                            'bg-info-subtle text-info' => $entry->entry_type === JournalEntryType::Referral,
                        ])><i class="ri-sticky-note-line"></i></span>
                        <div class="flex-grow-1 border-bottom pb-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <span class="fw-semibold">{{ $entry->title }}
                                    <span class="badge bg-light text-muted ms-1">{{ $entry->entry_type->label() }}</span>
                                    @if ($entry->visible_to_patient)
                                        <span class="badge bg-success-subtle text-success ms-1" title="Visible in the client portal"><i class="ri-eye-line"></i></span>
                                    @endif
                                </span>
                                <span class="fs-12 text-muted">{{ $entry->recorded_at->format('d M Y · g:i A') }}</span>
                            </div>
                            @if ($entry->body)
                                <p class="mb-1 mt-2" style="white-space: pre-line">{{ $entry->body }}</p>
                            @endif
                            <div class="d-flex gap-3 fs-12">
                                <span class="text-muted">{{ $entry->author?->name ?? 'System' }}</span>
                                <button type="button" class="btn btn-link btn-sm p-0" wire:click="edit({{ $entry->id }})">Edit</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-danger"
                                        x-on:click="otoConfirm('Delete this journal entry?', '', 'Delete').then(ok => ok && $wire.delete({{ $entry->id }}))">Delete</button>
                            </div>
                        </div>
                    </li>
                @endif
            @empty
                <li class="text-center text-muted py-5">Nothing in the journal yet.</li>
            @endforelse
        </ul>
    </div>
</div>
