<?php

use App\Diagnostics\Catalog;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Offline\Laptop;
use App\Reports\BlockCatalog;
use App\Reports\ClinicalReport;
use App\Reports\TemplateRepository;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/* Print wizard: client → session → template → print preview or PDF (like OtoAccess's Print Wizard). */
new #[Layout('layouts.app')] class extends Component {
    #[Url(as: 'client')]
    public ?int $clientId = null;

    #[Url(as: 'session')]
    public ?int $sessionId = null;

    #[Url(as: 'template')]
    public string $templateKey = '';

    /** Clinical report only: letterhead paper, printed header and footer, or neither. Starts with the one used last. */
    #[Url]
    public string $paper = '';

    public string $search = '';

    public function mount(TemplateRepository $templates): void
    {
        $lab = auth()->user()->lab;

        if ($this->sessionId && $session = AudiologySession::find($this->sessionId)) {
            $this->clientId = $session->patient_id;
        } elseif ($this->clientId && ! Patient::whereKey($this->clientId)->exists()) {
            $this->clientId = null;
        }

        if ($this->clientId && ! $this->sessionId) {
            $this->sessionId = AudiologySession::where('patient_id', $this->clientId)->latest('session_datetime')->value('id');
        }

        if (! $templates->find($lab, $this->templateKey)) {
            $this->templateKey = $templates->defaultKey($lab);
        }
        $this->paper = ClinicalReport::paper($this->paper, $lab);
    }

    public function rendering($view): void
    {
        $view->title('Print wizard');
    }

    #[Computed]
    public function client(): ?Patient
    {
        return $this->clientId ? Patient::find($this->clientId) : null;
    }

    #[Computed]
    public function clients()
    {
        $term = trim($this->search);

        return Patient::query()
            ->whereNotNull('last_session_at')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('person_id', 'like', "%{$term}%")))
            ->orderByDesc('last_session_at')
            ->limit(12)
            ->get();
    }

    #[Computed]
    public function sessions()
    {
        return $this->clientId
            ? AudiologySession::where('patient_id', $this->clientId)
                ->withCount(['audiogramPoints', 'tympanometryRecords'])
                ->with('modules:id,audiology_session_id,module_key')
                ->latest('session_datetime')->get()
            : collect();
    }

    #[Computed]
    public function templates()
    {
        return app(TemplateRepository::class)->forLab(auth()->user()->lab)
            ->sortBy(fn ($t) => [! $t['default'], ! $t['favourite'], ! $t['builtin'], $t['name']])
            ->values();
    }

    public function chooseClient(int $id): void
    {
        $this->clientId = Patient::findOrFail($id)->id;
        $this->sessionId = AudiologySession::where('patient_id', $id)->latest('session_datetime')->value('id');
        unset($this->client, $this->sessions);
    }

    public function chooseSession(int $id): void
    {
        $this->sessionId = AudiologySession::where('patient_id', $this->clientId)->findOrFail($id)->id;
    }

    public function chooseTemplate(string $key): void
    {
        abort_unless($this->templates->firstWhere('key', $key), 404);
        $this->templateKey = $key;
    }

    public function updatedPaper(): void
    {
        $this->paper = ClinicalReport::paper($this->paper);
        $lab = auth()->user()->lab;
        // A laptop that was offline for too long can still print, but remembers nothing new.
        if ($lab->setting('reports.paper') !== $this->paper && ! Laptop::isExpired()) {
            $settings = $lab->settings_json ?? [];
            data_set($settings, 'reports.paper', $this->paper);
            $lab->update(['settings_json' => $settings]);
        }
    }

    /** Address parameters for the preview and the PDF. */
    public function printQuery(): array
    {
        $dynamic = $this->templates->firstWhere('key', $this->templateKey)['dynamic'] ?? false;

        return ['template' => $this->templateKey, ...($dynamic ? ['paper' => $this->paper] : [])];
    }

    /** Tests recorded in a session, as short badges. */
    public function badges(AudiologySession $session): array
    {
        $badges = [];
        if ($session->audiogram_points_count) {
            $badges[] = 'AUD';
        }
        if ($session->tympanometry_records_count) {
            $badges[] = 'IMP';
        }
        foreach ($session->modules as $module) {
            $badges[] = Catalog::exists($module->module_key) ? Catalog::get($module->module_key)['label'] : $module->module_key;
        }

        return $badges;
    }
}; ?>

@php
    $groupColors = ['general' => '#94a3b8', 'aud' => '#ef4444', 'imp' => '#3b82f6', 'tf' => '#0ea5e9', 'speech' => '#8b5cf6', 'oae' => '#14b8a6', 'abr' => '#f59e0b', 'rem' => '#10b981', 'hit' => '#64748b', 'vo' => '#ec4899'];
@endphp

<div>
    <x-page-header title="Print wizard" subtitle="Choose a client, a session and a report template, then preview, print or download the PDF." />

    <div class="row g-4">
        {{-- 1. Client --}}
        <div class="col-xl-3">
            <div class="card mb-0 h-100">
                <div class="card-header py-3"><h6 class="mb-0 fw-semibold"><span class="badge bg-primary rounded-pill me-2">1</span>Client</h6></div>
                <div class="card-body pb-2 flex-grow-0">
                    <div class="form-icon">
                        <input type="search" wire:model.live.debounce.250ms="search" class="form-control form-control-icon" placeholder="Search name or Person ID…" aria-label="Search clients">
                        <i class="ri-search-2-line text-muted"></i>
                    </div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($this->clients as $c)
                        <button type="button" wire:key="cl-{{ $c->id }}" wire:click="chooseClient({{ $c->id }})"
                                @class(['list-group-item list-group-item-action py-2', 'active' => $c->id === $clientId])>
                            <span class="d-block fw-medium">{{ $c->full_name }}</span>
                            <span @class(['d-block fs-12', 'text-white-50' => $c->id === $clientId, 'text-muted' => $c->id !== $clientId])>{{ $c->person_id }} · last {{ $c->last_session_at->format('d M Y') }}</span>
                        </button>
                    @empty
                        <div class="list-group-item text-muted fs-13">No clients with sessions found.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- 2. Session --}}
        <div class="col-xl-3">
            <div class="card mb-0 h-100">
                <div class="card-header py-3"><h6 class="mb-0 fw-semibold"><span class="badge bg-primary rounded-pill me-2">2</span>Session</h6></div>
                @if (! $this->client)
                    <div class="card-body text-muted">Pick a client first.</div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($this->sessions as $s)
                            <button type="button" wire:key="se-{{ $s->id }}" wire:click="chooseSession({{ $s->id }})"
                                    @class(['list-group-item list-group-item-action py-3', 'active' => $s->id === $sessionId])>
                                <span class="d-flex justify-content-between">
                                    <span class="fw-medium">{{ $s->session_datetime->format('d M Y, H:i') }}</span>
                                    <span class="fs-12">{{ $s->examiner_name }}</span>
                                </span>
                                <span class="d-flex flex-wrap gap-1 mt-2">
                                    @forelse ($this->badges($s) as $badge)
                                        <span @class(['badge', 'bg-white text-primary' => $s->id === $sessionId, 'bg-light text-body' => $s->id !== $sessionId])>{{ $badge }}</span>
                                    @empty
                                        <span class="fs-12 opacity-75">No results yet</span>
                                    @endforelse
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- 3. Template + actions --}}
        <div class="col-xl-6">
            <div class="card mb-0 h-100">
                <div class="card-header py-3 d-flex align-items-center">
                    <h6 class="mb-0 fw-semibold flex-grow-1"><span class="badge bg-primary rounded-pill me-2">3</span>Report</h6>
                    @unless (isset($this->printQuery()['paper']))
                        <a href="{{ route('lab.report-designer', ['template' => $templateKey]) }}" wire:navigate class="btn btn-sm btn-light"><i class="ri-layout-masonry-line me-1"></i>Open in designer</a>
                    @endunless
                </div>
                @if (isset($this->printQuery()['paper']))
                    <fieldset class="px-4 pt-3">
                        <legend class="fs-13 fw-semibold mb-2">Paper</legend>
                        @foreach (ClinicalReport::PAPERS as $value => $label)
                            <div class="form-check mb-1" wire:key="paper-{{ $value }}">
                                <input class="form-check-input" type="radio" name="paper" id="paper-{{ $value }}" value="{{ $value }}" wire:model.live="paper">
                                <label class="form-check-label" for="paper-{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </fieldset>
                @endif
                <div class="card-body">
                    <div class="row g-3">
                        @foreach ($this->templates as $t)
                            @php
                                $layout = $t['layout'];
                                [$pw, $ph] = \App\Reports\Layout::size($layout['orientation'] ?? 'portrait', $layout['size'] ?? 'a4');
                            @endphp
                            <div class="col-sm-6 col-xxl-4" wire:key="tp-{{ $t['key'] }}">
                                <button type="button" wire:click="chooseTemplate('{{ $t['key'] }}')"
                                        @class(['oto-template-card w-100 text-start', 'is-active' => $t['key'] === $templateKey])>
                                    {{-- Miniature of the first page: one rectangle per block, coloured by block group --}}
                                    <svg viewBox="0 0 {{ $pw }} {{ $ph }}" class="oto-template-thumb" aria-hidden="true">
                                        <rect width="{{ $pw }}" height="{{ $ph }}" fill="#fff"/>
                                        @foreach ($layout['pages'][0]['blocks'] ?? [] as $b)
                                            @continue(! BlockCatalog::exists($b['type']))
                                            <rect x="{{ $b['x'] }}" y="{{ $b['y'] }}" width="{{ $b['w'] }}" height="{{ $b['h'] }}" rx="1.5"
                                                  fill="{{ $groupColors[BlockCatalog::get($b['type'])['group']] }}" fill-opacity="0.28"
                                                  stroke="{{ $groupColors[BlockCatalog::get($b['type'])['group']] }}" stroke-width="0.6"/>
                                        @endforeach
                                    </svg>
                                    <span class="d-flex align-items-center gap-1 mt-2">
                                        <span class="fw-semibold text-truncate">{{ $t['name'] }}</span>
                                        @if ($t['favourite'])<i class="ri-star-fill text-warning"></i>@endif
                                    </span>
                                    <span class="d-flex flex-wrap gap-1 mt-1">
                                        @if ($t['default'])<span class="badge bg-success-subtle text-success">Default</span>@endif
                                        <span class="badge bg-light text-body">{{ $t['builtin'] ? 'Built-in' : 'Custom' }}</span>
                                        <span class="badge bg-light text-body">{{ $t['dynamic'] ? 'Page per test' : count($layout['pages']).' '.str('page')->plural(count($layout['pages'])) }}</span>
                                    </span>
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="card-footer d-flex flex-wrap align-items-center gap-2 py-3">
                    @if ($sessionId)
                        <span class="text-muted fs-13 me-auto">{{ $this->client?->full_name }} · {{ $this->sessions->firstWhere('id', $sessionId)?->session_datetime->format('d M Y') }}</span>
                        <a class="btn btn-light" target="_blank" rel="noopener" href="{{ route('lab.reports.preview', [$sessionId, ...$this->printQuery()]) }}">
                            <i class="ri-eye-line me-1"></i>Print preview
                        </a>
                        <a class="btn btn-primary" data-download href="{{ route('lab.reports.pdf', [$sessionId, ...$this->printQuery()]) }}">
                            <i class="ri-file-pdf-2-line me-1"></i>Download PDF
                        </a>
                    @else
                        <span class="text-muted">Choose a client and session to print.</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
