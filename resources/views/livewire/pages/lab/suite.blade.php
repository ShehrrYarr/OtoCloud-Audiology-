<?php

use App\Enums\SessionStatus;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/*
 * Diagnostic Suite for one client: the "Protocols and sessions" panel on the
 * left, AUD / IMP on the right (vertical tabs like the desktop app).
 * Session details save as you leave each field.
 */
new #[Layout('layouts.app')] class extends Component {
    public const PROTOCOLS = ['Diagnostic Suite', 'Tymp 226', 'Screening', 'Paediatric', 'Hearing aid fitting'];

    /** @return list<string> */
    public static function tabs(): array
    {
        return ['aud', 'imp', ...array_keys(\App\Diagnostics\Catalog::GROUPS), 'report'];
    }

    #[Locked]
    public int $patientId;

    #[Locked]
    public string $test = 'aud';

    #[Url(as: 'session', history: true)]
    public ?int $sessionId = null;

    public string $protocol_name = 'Diagnostic Suite';

    public ?string $session_datetime = null;

    public string $examiner_name = '';

    public string $status = 'draft';

    public string $comments = '';

    public string $diagnosis = '';

    public string $recommendations = '';

    public function mount(Patient $patient, string $test): void
    {
        $this->authorize('update', $patient);
        abort_unless(in_array($test, self::tabs(), true), 404);

        $this->patientId = $patient->id;
        $this->test = $test;

        $session = $this->sessionId
            ? $patient->audiologySessions()->find($this->sessionId)
            : $patient->audiologySessions()->latest('session_datetime')->first();

        $this->loadSession($session);
    }

    public function rendering($view): void
    {
        $view->title($this->tabLabel().' · '.$this->patient->full_name);
    }

    public function tabLabel(?string $test = null): string
    {
        $test ??= $this->test;

        return match ($test) {
            'aud' => 'AUD',
            'imp' => 'IMP',
            'report' => 'Report',
            default => \App\Diagnostics\Catalog::GROUPS[$test]['label'],
        };
    }

    #[Computed]
    public function patient(): Patient
    {
        return Patient::findOrFail($this->patientId);
    }

    #[Computed]
    public function session(): ?AudiologySession
    {
        return $this->sessionId ? $this->patient->audiologySessions()->find($this->sessionId) : null;
    }

    #[Computed]
    public function sessions()
    {
        return $this->patient->audiologySessions()->latest('session_datetime')->get(['id', 'session_datetime', 'protocol_name', 'status']);
    }

    public function switchSession(int $id): void
    {
        $this->loadSession($this->patient->audiologySessions()->findOrFail($id));
    }

    public function newSession(AuditLogger $audit): void
    {
        $session = AudiologySession::create([
            'patient_id' => $this->patientId,
            'protocol_name' => $this->test === 'imp' ? 'Tymp 226' : 'Diagnostic Suite',
            'session_datetime' => ClinicClock::now(),
            'examiner_name' => $this->defaultExaminer(),
            'status' => SessionStatus::Draft,
        ]);

        $audit->log('session.created', $session, 'Session started for '.$this->patient->full_name);
        $this->loadSession($session);
        unset($this->sessions);
    }

    public function updated(string $property): void
    {
        if (! in_array($property, ['protocol_name', 'session_datetime', 'examiner_name', 'status', 'comments', 'diagnosis', 'recommendations'], true)) {
            return;
        }

        $session = $this->session;
        abort_unless($session, 404);

        $data = $this->validate([
            'protocol_name' => ['required', Rule::in(self::PROTOCOLS)],
            'session_datetime' => ['required', 'date'],
            'examiner_name' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::enum(SessionStatus::class)],
            'comments' => ['nullable', 'string', 'max:5000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'recommendations' => ['nullable', 'string', 'max:5000'],
        ]);

        $session->update(array_map(fn ($v) => $v === '' ? null : $v, $data));
        unset($this->sessions, $this->session);
        $this->dispatch('session-saved');
    }

    public function deleteSession(AuditLogger $audit): void
    {
        $session = $this->session;
        abort_unless($session, 404);

        $audit->log('session.deleted', $session, 'Session of '.$session->session_datetime->format('d M Y H:i').' deleted for '.$this->patient->full_name);
        $session->delete();

        unset($this->sessions);
        $this->loadSession($this->patient->audiologySessions()->latest('session_datetime')->first());
        $this->dispatch('toast', message: 'Session deleted.', type: 'secondary');
    }

    private function loadSession(?AudiologySession $session): void
    {
        $this->resetValidation();
        $this->sessionId = $session?->id;
        unset($this->session);

        $this->protocol_name = $session->protocol_name ?? 'Diagnostic Suite';
        $this->session_datetime = $session?->session_datetime->format('Y-m-d\TH:i');
        $this->examiner_name = (string) ($session?->examiner_name);
        $this->status = $session?->status->value ?? 'draft';
        $this->comments = (string) ($session?->comments);
        $this->diagnosis = (string) ($session?->diagnosis);
        $this->recommendations = (string) ($session?->recommendations);
    }

    private function defaultExaminer(): string
    {
        return $this->sessions->first()?->examiner_name
            ?? collect(preg_split('/\s+/', auth()->user()->name))->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->take(3)->implode('');
    }
}; ?>

@php($patient = $this->patient)
<div class="oto-suite">
    {{-- One slim line: who, where, and Print (more room for the test below). --}}
    <div class="oto-suite-head d-flex flex-wrap align-items-center column-gap-3 row-gap-1 mb-3">
        <h4 class="mb-0 fw-semibold fs-5">Diagnostic Suite — {{ $patient->full_name }}</h4>
        <nav aria-label="Breadcrumb">
            <ol class="breadcrumb breadcrumb-arrow mb-0 fs-13">
                <li class="breadcrumb-item"><a href="{{ route('lab.clients', ['client' => $patient->id]) }}" wire:navigate>Clients</a></li>
                <li class="breadcrumb-item"><a href="{{ route('lab.clients', ['client' => $patient->id]) }}" wire:navigate>{{ $patient->person_id }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ match ($test) { 'aud' => 'Audiometry', 'imp' => 'Tympanometry', default => $this->tabLabel() } }}</li>
            </ol>
        </nav>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <span class="text-muted fs-13">{{ $patient->gender->label() }} · {{ $patient->birth_date->format('d/m/Y') }} · age {{ $patient->age() }}</span>
            @if ($sessionId)
                <a href="{{ route('lab.reports', ['session' => $sessionId]) }}" wire:navigate class="btn btn-sm btn-primary py-1"><i class="ri-printer-line me-1"></i>Print</a>
            @endif
        </div>
    </div>

    <div class="row g-3">
        {{-- Left panel: Protocols and sessions --}}
        <div class="col-xxl-2 col-xl-3">
            <div class="card oto-suite-panel mb-3">
                <div class="card-header py-2 px-3 d-flex align-items-center gap-2"><h6 class="mb-0 fw-semibold me-auto">Protocols and sessions</h6><span class="oto-save-status" data-save-status wire:ignore data-save-ignore="switchSession,newSession,deleteSession"></span></div>
                <div class="card-body p-3">
                    @if ($sessionId)
                        <label class="form-label fs-12 text-muted mb-1" for="protocol_name">Protocol</label>
                        <select id="protocol_name" wire:model.live="protocol_name" class="form-select form-select-sm mb-2">
                            @foreach ($this::PROTOCOLS as $protocol)
                                <option value="{{ $protocol }}" wire:key="proto-{{ $loop->index }}">{{ $protocol }}</option>
                            @endforeach
                        </select>
                    @endif

                    <label class="form-label fs-12 text-muted mb-1" for="session-select">Session</label>
                    <div class="d-flex gap-2 mb-2">
                        <select id="session-select" class="form-select form-select-sm" x-on:change="$wire.switchSession(Number($event.target.value))" @disabled($this->sessions->isEmpty())>
                            @forelse ($this->sessions as $s)
                                <option value="{{ $s->id }}" @selected($s->id === $sessionId) wire:key="sess-{{ $s->id }}">
                                    {{ $s->session_datetime->format('d/m/Y g:i A') }}{{ $s->status === SessionStatus::Draft ? ' · draft' : '' }}
                                </option>
                            @empty
                                <option>No sessions yet</option>
                            @endforelse
                        </select>
                        <button type="button" class="btn btn-sm btn-primary flex-shrink-0" wire:click="newSession" title="New session" data-bs-toggle="tooltip">
                            <i class="ri-add-line"></i>
                        </button>
                    </div>

                    @if ($sessionId)
                        <label class="form-label fs-12 text-muted mb-1" for="session-datetime">Date &amp; time</label>
                        <x-date-picker model="session_datetime" id="session-datetime" :timepicker="true" class="mb-2" wire:key="sess-dp-{{ $sessionId }}" />

                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label fs-12 text-muted mb-1" for="examiner_name">Examiner</label>
                                <input id="examiner_name" type="text" wire:model.blur="examiner_name" class="form-control form-control-sm" maxlength="100">
                            </div>
                            <div class="col-6">
                                <label class="form-label fs-12 text-muted mb-1" for="status">Status</label>
                                <select id="status" wire:model.live="status" class="form-select form-select-sm">
                                    @foreach (SessionStatus::cases() as $case)
                                        <option value="{{ $case->value }}" wire:key="ss-{{ $case->value }}">{{ $case->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div x-data="{ open: @js(filled($comments) || filled($diagnosis)) }">
                            <button type="button" class="btn btn-sm btn-light w-100 d-flex justify-content-between align-items-center" x-on:click="open = !open">
                                <span><i class="ri-chat-3-line me-1"></i>Comments &amp; findings</span>
                                <i class="ri-arrow-down-s-line" :class="open && 'rotate-180'"></i>
                            </button>
                            <div x-show="open" x-collapse class="pt-2">
                                <label class="form-label fs-12 text-muted mb-1" for="comments">Comments</label>
                                <textarea id="comments" rows="2" wire:model.blur="comments" class="form-control form-control-sm mb-2"></textarea>
                                <label class="form-label fs-12 text-muted mb-1" for="diagnosis">Diagnosis / impression</label>
                                <textarea id="diagnosis" rows="2" wire:model.blur="diagnosis" class="form-control form-control-sm mb-2"></textarea>
                                <label class="form-label fs-12 text-muted mb-1" for="recommendations">Recommendations</label>
                                <textarea id="recommendations" rows="2" wire:model.blur="recommendations" class="form-control form-control-sm"></textarea>
                            </div>
                        </div>

                        @error('session_datetime') <div class="text-danger fs-12 mt-2" role="alert">{{ $message }}</div> @enderror

                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="fs-12 text-success" x-data="{ shown: false }" x-on:session-saved.window="shown = true; clearTimeout($el._t); $el._t = setTimeout(() => shown = false, 1500)" x-show="shown" x-transition>
                                <i class="ri-check-line"></i> Saved
                            </span>
                            <button type="button" class="btn btn-sm btn-link text-danger ms-auto px-0"
                                    x-on:click="otoConfirm('Delete this session?', 'Its audiogram, tympanograms, reflexes and extended tests will be removed.', 'Delete session').then(ok => ok && $wire.deleteSession())">
                                Delete session
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Test area + vertical AUD / IMP tabs --}}
        <div class="col-xxl-10 col-xl-9">
            <div class="d-flex gap-3 align-items-start oto-suite-area">
                <div class="flex-grow-1 min-w-0">
                    @if (! $sessionId)
                        <div class="card mb-0">
                            <div class="card-body text-center py-10">
                                <span class="avatar avatar-xl avatar-title rounded-circle bg-primary-subtle text-primary fs-2 mx-auto mb-4"><i class="ri-pulse-line"></i></span>
                                <h5>No sessions for {{ $patient->first_name }} yet</h5>
                                <p class="text-muted">Start a session to enter audiometry and tympanometry results manually.</p>
                                <button type="button" class="btn btn-primary" wire:click="newSession"><i class="ri-add-line me-1"></i>Start new session</button>
                            </div>
                        </div>
                    @elseif ($test === 'aud')
                        <livewire:suite.audiometry :session="$this->session" :key="'aud-'.$sessionId" />
                    @elseif ($test === 'imp')
                        <livewire:suite.tympanometry :session="$this->session" :key="'imp-'.$sessionId" />
                    @elseif ($test === 'report')
                        <livewire:suite.report :session="$this->session" :key="'report-'.$sessionId" />
                    @else
                        <livewire:suite.modules :session="$this->session" :group="$test" :key="'grp-'.$test.'-'.$sessionId" />
                    @endif
                </div>

                <nav class="oto-suite-tabs nav flex-column nav-pills flex-shrink-0" aria-label="Diagnostic Suite tests">
                    @foreach ($this::tabs() as $tab)
                        <a href="{{ route('lab.suite', ['patient' => $patient, 'test' => $tab, 'session' => $sessionId]) }}" wire:navigate wire:key="tab-{{ $tab }}"
                           @class(['nav-link', 'active' => $test === $tab])>{{ strtoupper($this->tabLabel($tab)) }}</a>
                    @endforeach
                </nav>
            </div>
        </div>
    </div>
</div>
