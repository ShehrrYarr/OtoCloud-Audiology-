<?php

use App\Diagnostics\Calculations;
use App\Diagnostics\Catalog;
use App\Models\AudiologySession;
use App\Models\DiagnosticModuleData;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/*
 * One extended test (Speech table, SISI, DPOAE, …) rendered from App\Diagnostics\Catalog.
 * Each field saves when it is left; an invalid value is flagged and simply not stored.
 */
new class extends Component {
    use WithFileUploads;

    #[Locked]
    public int $sessionId;

    #[Locked]
    public string $moduleKey;

    public array $data = [];

    /** Pending Video Otoscopy uploads, by ear. */
    public array $photos = ['right' => [], 'left' => []];

    public function mount(AudiologySession $session, string $module): void
    {
        $this->authorize('update', $session->patient);
        abort_unless(Catalog::exists($module), 404);

        $this->sessionId = $session->id;
        $this->moduleKey = $module;
        $defaults = Catalog::defaults($module);
        // A saved test keeps its own values; only its empty tick lists are added.
        $this->data = ($saved = $this->record()?->payload_json) ? [...array_filter($defaults, fn ($v) => $v === []), ...$saved] : $defaults;
    }

    #[Computed]
    public function definition(): array
    {
        return Catalog::get($this->moduleKey);
    }

    #[Computed]
    public function session(): AudiologySession
    {
        return AudiologySession::findOrFail($this->sessionId);
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'data')) {
            $this->persist();
        }
    }

    /** The definition's 'quick' button, e.g. "Both ears normal". What was typed is kept. */
    public function fillQuick(): void
    {
        abort_unless(isset($this->definition['quick']), 400);

        $this->data = [...$this->data, ...$this->definition['quick']['values']];
        $this->persist();
    }

    public function addRow(string $list): void
    {
        $section = $this->section($list, 'list');
        $rows = $this->data[$list] ?? [];
        abort_if(count($rows) >= ($section['max'] ?? 50), 422);

        $last = end($rows) ?: [];
        // Carry the condition forward so a run of points is quick to enter.
        $this->data[$list] = [...$rows, Arr::only($last, ['condition'])];
    }

    public function removeRow(string $list, int $index): void
    {
        $this->section($list, 'list');
        $rows = $this->data[$list] ?? [];
        array_splice($rows, $index, 1);
        $this->data[$list] = $rows;
        $this->persist();
    }

    public function updatedPhotos($value, string $ear): void
    {
        abort_unless(isset(Catalog::EARS[$ear]), 400);
        $section = $this->section('images', 'images');

        $this->validate(["photos.{$ear}.*" => ['image', 'max:8192']], [], ["photos.{$ear}.*" => 'picture']);

        $existing = $this->data['images'][$ear] ?? [];
        $room = $section['max'] - count($existing);
        $quota = app(\App\Services\StorageQuota::class);
        $quota->ensureRoom($this->session->lab, array_slice($this->photos[$ear], 0, max(0, $room)), "photos.{$ear}");

        foreach (array_slice($this->photos[$ear], 0, max(0, $room)) as $photo) {
            $existing[] = $photo->store("labs/{$this->session->lab_id}/sessions/{$this->sessionId}/otoscopy", \App\Support\LabFiles::DISK);
        }

        if (count($this->photos[$ear]) > $room) {
            $this->addError("photos.{$ear}", "Up to {$section['max']} pictures per ear.");
        }

        $quota->forget($this->session->lab_id);
        $this->photos[$ear] = [];
        $this->data['images'][$ear] = $existing;
        $this->persist();
    }

    public function removeImage(string $ear, int $index): void
    {
        $path = $this->data['images'][$ear][$index] ?? null;
        abort_unless($path, 404);

        \App\Support\LabFiles::disk()->delete($path);
        $images = $this->data['images'][$ear];
        array_splice($images, $index, 1);
        $this->data['images'][$ear] = $images;
        $this->persist();
    }

    public function clear(AuditLogger $audit): void
    {
        foreach ($this->data['images'] ?? [] as $paths) {
            \App\Support\LabFiles::disk()->delete($paths);
        }

        if ($record = $this->record()) {
            $audit->log('module.cleared', $record, $this->definition['label'].' cleared');
            $record->delete();
        }

        $this->data = Catalog::defaults($this->moduleKey);
        $this->resetValidation();
        $this->dispatch('module-saved', module: $this->moduleKey);
    }

    /** Value of a computed cell for the form. */
    public function computed(string $fn, array $row): string
    {
        $value = Calculations::compute($fn, $row, $this->data);

        return $value === null ? '—' : (string) $value;
    }

    private function persist(): void
    {
        $validator = Validator::make($this->data, Catalog::rules($this->moduleKey));
        $payload = $this->data;

        $this->resetErrorBag();
        foreach ($validator->errors()->messages() as $path => $messages) {
            $this->addError("data.{$path}", str_replace(str_replace('.', ' ', $path), 'value', $messages[0]));
            Arr::forget($payload, $path);
        }

        $payload = Catalog::cleanPayload($this->moduleKey, $payload);
        $record = $this->record();

        if ($payload === []) {
            $record?->delete();
        } else {
            DiagnosticModuleData::updateOrCreate(
                ['audiology_session_id' => $this->sessionId, 'module_key' => $this->moduleKey],
                ['payload_json' => $payload],
            );
        }

        $this->dispatch('module-saved', module: $this->moduleKey);
    }

    private function record(): ?DiagnosticModuleData
    {
        return DiagnosticModuleData::where('audiology_session_id', $this->sessionId)->where('module_key', $this->moduleKey)->first();
    }

    private function section(string $key, string $type): array
    {
        return collect($this->definition['sections'])->first(fn ($s) => $s['type'] === $type && ($s['key'] ?? null) === $key)
            ?? abort(400);
    }
}; ?>

@php
    $definition = $this->definition;
    $earTone = ['right' => 'text-danger', 'left' => 'text-primary'];
    $summary = Calculations::summary($moduleKey, $data);
@endphp

<div class="card mb-0 oto-module">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
            <h5 class="card-title mb-1">{{ $definition['label'] }}</h5>
            <p class="text-muted fs-12 mb-0">{{ $definition['intro'] }}</p>
        </div>
        <span class="oto-save-status" data-save-status wire:ignore data-save-ignore="addRow"></span>
        @isset($definition['quick'])
            <button type="button" class="btn btn-sm btn-primary" wire:click="fillQuick"><i class="ri-check-double-line me-1"></i>{{ $definition['quick']['label'] }}</button>
        @endisset
        @if ($data != Catalog::defaults($moduleKey))
            <button type="button" class="btn btn-sm btn-light text-danger"
                    x-on:click="otoConfirm('Clear {{ $definition['label'] }}?', 'All values entered for this test in this session will be removed.', 'Clear').then(ok => ok && $wire.clear())">
                <i class="ri-delete-bin-line me-1"></i>Clear
            </button>
        @endif
    </div>

    <div class="card-body">
        @foreach ($definition['sections'] as $sIndex => $section)
            <div class="mb-4" wire:key="sec-{{ $sIndex }}">
                @if (! empty($section['title']))
                    <h6 class="fw-semibold mb-3">{{ $section['title'] }}</h6>
                @endif

                {{-- Scalar fields --}}
                @if ($section['type'] === 'fields')
                    <div class="row g-4">
                    @foreach (($section['ears'] ?? false) ? Catalog::EARS : ['' => ''] as $ear => $earLabel)
                    <div @class(['col-lg-6' => $ear, 'col-12' => ! $ear]) wire:key="fe-{{ $ear ?: 'all' }}">
                    <div class="row g-3">
                        @foreach (collect($section['fields'])->filter(fn ($f) => ! $ear || $f['ear'] === $ear) as $field)
                            @php($path = 'data.'.$field['key'])
                            <div @class(['col-12' => in_array($field['type'], ['textarea', 'checks']), 'col-md-6 col-xl-4' => ! in_array($field['type'], ['textarea', 'checks'])]) wire:key="f-{{ $field['key'] }}">
                                @if ($field['type'] === 'checks')
                                    <div @class(['form-label fs-13 mb-1', $earTone[$ear] ?? '', 'fw-semibold' => $ear]) id="m-{{ $moduleKey }}-{{ $field['key'] }}">{{ $field['label'] }}</div>
                                @else
                                <label class="form-label fs-13 mb-1" for="m-{{ $moduleKey }}-{{ $field['key'] }}">{{ $field['label'] }}
                                    @if (! empty($field['unit'])) <span class="text-muted">({{ $field['unit'] }})</span> @endif
                                </label>
                                @endif
                                @switch($field['type'])
                                    @case('textarea')
                                        <textarea id="m-{{ $moduleKey }}-{{ $field['key'] }}" rows="2" wire:model.blur="{{ $path }}" class="form-control @error($path) is-invalid @enderror"></textarea>
                                        @break
                                    @case('select')
                                        <select id="m-{{ $moduleKey }}-{{ $field['key'] }}" wire:model.change="{{ $path }}" class="form-select @error($path) is-invalid @enderror">
                                            <option value="">—</option>
                                            @foreach ($field['options'] as $value => $label)
                                                <option value="{{ $value }}" wire:key="o-{{ $field['key'] }}-{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @break
                                    @case('checks')
                                        <div class="d-flex flex-wrap gap-2" role="group" aria-labelledby="m-{{ $moduleKey }}-{{ $field['key'] }}">
                                            @foreach ($field['options'] as $value => $label)
                                                <input type="checkbox" class="btn-check" id="m-{{ $moduleKey }}-{{ $field['key'] }}-{{ $value }}" value="{{ $value }}" wire:model.change="{{ $path }}" wire:key="c-{{ $field['key'] }}-{{ $value }}">
                                                <label class="btn btn-sm btn-outline-secondary" for="m-{{ $moduleKey }}-{{ $field['key'] }}-{{ $value }}">{{ $label }}</label>
                                            @endforeach
                                        </div>
                                        @break
                                    @case('computed')
                                        <div class="form-control bg-body-tertiary fw-semibold">{{ $this->computed($field['compute'], $data) }}</div>
                                        @break
                                    @default
                                        <input id="m-{{ $moduleKey }}-{{ $field['key'] }}" type="{{ $field['type'] === 'number' ? 'number' : 'text' }}"
                                               @if ($field['type'] === 'number') step="{{ $field['step'] ?? 1 }}" min="{{ $field['min'] }}" max="{{ $field['max'] }}" @endif
                                               wire:model.blur="{{ $path }}" class="form-control @error($path) is-invalid @enderror">
                                @endswitch
                                @error($path) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>
                    </div>
                    @endforeach
                    </div>
                @endif

                {{-- Fixed grids (optionally one per ear) --}}
                @if ($section['type'] === 'grid')
                    <div class="row g-3">
                        @foreach (($section['ears'] ?? false) ? Catalog::EARS : [null => null] as $ear => $earLabel)
                            @php($prefix = $section['key'].($ear ? '.'.$ear : ''))
                            <div @class(['col-xl-6' => $ear && count($section['columns']) <= 5, 'col-12' => ! $ear || count($section['columns']) > 5]) wire:key="g-{{ $section['key'] }}-{{ $ear ?? 'all' }}">
                                @if ($ear)
                                    <div class="fw-semibold mb-2 {{ $earTone[$ear] }}">{{ $earLabel }}</div>
                                @endif
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0 oto-module-grid">
                                        <thead class="bg-body-tertiary">
                                            <tr>
                                                <th scope="col">{{ $section['row_label'] ?? '' }}</th>
                                                @foreach ($section['columns'] as $column)
                                                    <th scope="col" class="text-center text-nowrap" wire:key="gh-{{ $column['key'] }}">
                                                        {{ $column['label'] }} @if (! empty($column['unit'])) <span class="text-muted fw-normal fs-11">{{ $column['unit'] }}</span> @endif
                                                    </th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($section['rows'] as $rowKey => $rowLabel)
                                                @php($row = data_get($data, "{$prefix}.{$rowKey}", []))
                                                <tr wire:key="gr-{{ $prefix }}-{{ $rowKey }}">
                                                    <th scope="row" @class(['text-nowrap fw-medium', $earTone[$rowKey] ?? ''])>{{ $rowLabel }}</th>
                                                    @foreach ($section['columns'] as $column)
                                                        @php($path = "data.{$prefix}.{$rowKey}.{$column['key']}")
                                                        <td @class(['p-0', 'bg-body-tertiary text-center fw-semibold px-2' => $column['type'] === 'computed']) wire:key="gc-{{ $prefix }}-{{ $rowKey }}-{{ $column['key'] }}">
                                                            @if ($column['type'] === 'computed')
                                                                @php($value = $this->computed($column['compute'], is_array($row) ? $row : []))
                                                                <span @class(['text-success' => in_array($value, ['Yes', 'Positive']), 'text-danger' => in_array($value, ['No'])])>{{ $value }}</span>
                                                            @elseif ($column['type'] === 'select')
                                                                <select wire:model.change="{{ $path }}" aria-label="{{ $rowLabel }} {{ $column['label'] }}" class="form-select form-select-sm border-0 rounded-0 @error($path) is-invalid @enderror">
                                                                    <option value="">—</option>
                                                                    @foreach ($column['options'] as $value => $label)
                                                                        <option value="{{ $value }}">{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            @else
                                                                <input type="{{ $column['type'] === 'number' ? 'number' : 'text' }}" aria-label="{{ $rowLabel }} {{ $column['label'] }}"
                                                                       @if ($column['type'] === 'number') step="{{ $column['step'] ?? 1 }}" @endif
                                                                       wire:model.blur="{{ $path }}"
                                                                       title="{{ $errors->first($path) }}"
                                                                       class="form-control form-control-sm border-0 rounded-0 text-center @error($path) is-invalid @enderror">
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Lists the clinician extends --}}
                @if ($section['type'] === 'list')
                    @php($rows = $data[$section['key']] ?? [])
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-2 oto-module-grid">
                            <thead class="bg-body-tertiary">
                                <tr>
                                    <th scope="col" class="text-center" style="width: 3rem">#</th>
                                    @foreach ($section['columns'] as $column)
                                        <th scope="col" class="text-center" wire:key="lh-{{ $column['key'] }}">{{ $column['label'] }} @if (! empty($column['unit'])) <span class="text-muted fw-normal fs-11">{{ $column['unit'] }}</span> @endif</th>
                                    @endforeach
                                    <th scope="col" style="width: 3rem"><span class="visually-hidden">Remove</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $i => $row)
                                    <tr wire:key="lr-{{ $section['key'] }}-{{ $i }}-{{ count($rows) }}">
                                        <td class="text-center text-muted">{{ $i + 1 }}</td>
                                        @foreach ($section['columns'] as $column)
                                            @php($path = "data.{$section['key']}.{$i}.{$column['key']}")
                                            <td @class(['p-0', 'bg-body-tertiary text-center fw-semibold px-2' => $column['type'] === 'computed'])>
                                                @if ($column['type'] === 'computed')
                                                    {{ $this->computed($column['compute'], $row) }}
                                                @elseif ($column['type'] === 'select')
                                                    <select wire:model.change="{{ $path }}" aria-label="Row {{ $i + 1 }} {{ $column['label'] }}" class="form-select form-select-sm border-0 rounded-0 @error($path) is-invalid @enderror">
                                                        <option value="">—</option>
                                                        @foreach ($column['options'] as $value => $label)
                                                            <option value="{{ $value }}">{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="number" step="{{ $column['step'] ?? 1 }}" aria-label="Row {{ $i + 1 }} {{ $column['label'] }}" wire:model.blur="{{ $path }}"
                                                           title="{{ $errors->first($path) }}"
                                                           class="form-control form-control-sm border-0 rounded-0 text-center @error($path) is-invalid @enderror">
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-center p-0">
                                            <button type="button" class="btn btn-sm btn-link text-danger" wire:click="removeRow('{{ $section['key'] }}', {{ $i }})" title="Remove row"><i class="ri-close-line"></i></button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ count($section['columns']) + 2 }}" class="text-center text-muted py-3">No rows yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if (count($rows) < ($section['max'] ?? 50))
                        <button type="button" class="btn btn-sm btn-light" wire:click="addRow('{{ $section['key'] }}')"><i class="ri-add-line me-1"></i>Add row</button>
                    @endif
                @endif

                {{-- Video otoscopy pictures --}}
                @if ($section['type'] === 'images')
                    <div class="row g-3">
                        @foreach (Catalog::EARS as $ear => $earLabel)
                            <div class="col-md-6" wire:key="img-{{ $ear }}">
                                <div class="fw-semibold mb-2 {{ $earTone[$ear] }}">{{ $earLabel }} ear</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach ($data['images'][$ear] ?? [] as $i => $path)
                                        <div class="oto-otoscopy-thumb" wire:key="img-{{ $ear }}-{{ $i }}-{{ md5($path) }}">
                                            <img src="{{ \App\Support\LabFiles::url($path) }}" alt="{{ $earLabel }} ear capture {{ $i + 1 }}">
                                            <button type="button" class="btn btn-sm btn-danger" wire:click="removeImage('{{ $ear }}', {{ $i }})" title="Remove picture"><i class="ri-close-line"></i></button>
                                        </div>
                                    @endforeach
                                    @if (count($data['images'][$ear] ?? []) < $section['max'])
                                        <label class="oto-otoscopy-add" wire:loading.class="opacity-50" wire:target="photos.{{ $ear }}">
                                            <input type="file" accept="image/*" multiple class="d-none" wire:model="photos.{{ $ear }}">
                                            <i class="ri-image-add-line fs-3"></i>
                                            <span class="fs-12">Add pictures</span>
                                        </label>
                                    @endif
                                </div>
                                @error("photos.{$ear}") <div class="text-danger fs-12 mt-1" role="alert">{{ $message }}</div> @enderror
                                @error("photos.{$ear}.*") <div class="text-danger fs-12 mt-1" role="alert">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach

        {{-- Derived summary + live chart preview --}}
        @if ($summary !== [])
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ($summary as [$label, $value, $tone])
                    <span class="badge bg-{{ $tone }}-subtle text-{{ $tone }} fs-12 fw-medium" wire:key="sum-{{ $loop->index }}">{{ $label }}: <strong>{{ $value }}</strong></span>
                @endforeach
            </div>
        @endif

        @if (($definition['chart'] ?? null) && $data !== [])
            <div class="row g-3">
                @if ($definition['chart'] === 'speech')
                    <div class="col-lg-8 col-xl-6"><div class="oto-chart-frame">{!! \App\Charts\XYChart::speech($data)->render() !!}</div></div>
                @else
                    @foreach (Catalog::EARS as $ear => $earLabel)
                        <div class="col-lg-6" wire:key="chart-{{ $ear }}">
                            <div class="fw-semibold mb-1 {{ $earTone[$ear] }}">{{ $earLabel }}</div>
                            <div class="oto-chart-frame">{!! $definition['chart'] === 'dpgram' ? \App\Charts\XYChart::dpgram($data, $ear)->render() : \App\Charts\XYChart::rem($data, $ear)->render() !!}</div>
                        </div>
                    @endforeach
                @endif
            </div>
        @endif
    </div>
</div>
