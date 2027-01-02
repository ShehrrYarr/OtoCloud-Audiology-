<?php

use App\Models\AudiologySession;
use App\Models\ReportTemplate;
use App\Reports\BlockCatalog;
use App\Reports\BlockRenderer;
use App\Reports\BuiltInTemplates;
use App\Reports\Frame\Fonts;
use App\Reports\Frame\Frame;
use App\Reports\Frame\Renderer;
use App\Reports\Layout;
use App\Reports\ReportContext;
use App\Reports\TemplateRepository;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout as PageLayout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/*
 * Drag-and-drop report designer. Built-in templates are read-only (duplicate to edit);
 * lab templates are edited on an A4 canvas whose blocks are rendered by the same
 * Blade views as the printed report, using a real session of the lab as preview data.
 */
new #[PageLayout('layouts.app')] class extends Component {
    use WithFileUploads;

    #[Url(as: 'template')]
    public string $templateKey = '';

    #[Url(as: 'preview')]
    public ?int $previewSessionId = null;

    /** Image block upload. */
    public $upload;

    public function mount(TemplateRepository $templates): void
    {
        $lab = auth()->user()->lab;

        $keys = $templates->forDesigner($lab)->pluck('key');
        if (! $keys->contains($this->templateKey)) {
            $default = $templates->defaultKey($lab);
            $this->templateKey = $keys->contains($default) ? $default : 'audiogram';
        }

        if (! $this->previewSessionId || ! AudiologySession::whereKey($this->previewSessionId)->exists()) {
            // The most recent session that has an audiogram. Two indexed lookups: MySQL turns a
            // whereHas() here into a scan of every audiogram point in the lab (~1 s for busy labs).
            $recent = AudiologySession::query()->latest('session_datetime')->limit(50)->pluck('id');
            $withPoints = \App\Models\AudiogramPoint::query()->whereIn('audiology_session_id', $recent)->distinct()->pluck('audiology_session_id');
            $this->previewSessionId = $recent->first(fn ($id) => $withPoints->contains($id)) ?? $recent->first();
        }
    }

    public function rendering($view): void
    {
        $view->title('Report designer');
    }

    #[Computed]
    public function templates()
    {
        return app(TemplateRepository::class)->forDesigner(auth()->user()->lab);
    }

    #[Computed]
    public function current(): array
    {
        return $this->templates->firstWhere('key', $this->templateKey);
    }

    #[Computed]
    public function previewSessions()
    {
        return AudiologySession::query()->with('patient:id,first_name,last_name,person_id')
            ->latest('session_datetime')->limit(40)->get(['id', 'patient_id', 'session_datetime']);
    }

    /** HTML for blocks on the canvas, keyed by block id. */
    public function renderBlocks(array $blocks, int $pageIndex = 0, int $pageCount = 1): array
    {
        $labId = auth()->user()->lab_id;
        $layout = Layout::normalize(['pages' => [['blocks' => array_slice($blocks, 0, Layout::MAX_BLOCKS)]]], $labId);

        $session = $this->previewSessionId ? AudiologySession::find($this->previewSessionId) : null;
        $context = $session ? ReportContext::forSession($session) : ReportContext::blank(auth()->user()->lab);
        $context->design = true;
        $context->pageNumber = max(1, $pageIndex + 1);
        $context->pageCount = max(1, min(Layout::MAX_PAGES, $pageCount));

        $renderer = app(BlockRenderer::class);

        return collect($layout['pages'][0]['blocks'])
            ->mapWithKeys(fn (array $block) => [$block['id'] => $renderer->render($block, $context)])
            ->all();
    }

    /** The lab's header and footer behind the blocks. */
    public function renderFrame(int $pageIndex, int $pageCount, string $orientation): string
    {
        $context = ReportContext::blank(auth()->user()->lab);
        $context->pageNumber = max(1, $pageIndex + 1);
        $context->pageCount = max(1, min(Layout::MAX_PAGES, $pageCount));

        return Renderer::page(Frame::forLab($context->lab), $context, Layout::size($orientation)[0]);
    }

    /**
     * Puts the lab's header and footer on a template, or takes them off. The template's own logo,
     * clinic details and page numbers go, so that nothing is printed twice, and the rest moves between the two.
     */
    public function useFrame(array $layout, bool $on): array
    {
        $lab = auth()->user()->lab;
        $layout = Layout::normalize($layout, $lab->id);
        if (! $on) {
            return Arr::except($layout, 'frame');
        }
        $frame = Frame::forLab($lab);
        $double = ['logo', 'clinic', 'page_number', ...(Frame::hasSignature($frame) ? ['signature'] : [])];
        $from = INF;
        foreach ($layout['pages'] as &$page) {
            $page['blocks'] = array_values(array_filter($page['blocks'], fn ($b) => ! in_array($b['type'], $double, true) && ! ($b['type'] === 'line' && $b['y'] < 45)));
            $from = min($from, collect($page['blocks'])->min('y') ?? INF);
        }
        unset($page);
        $from = $from === INF ? 0 : $from;

        return Layout::normalize(Layout::refit([...$layout, 'frame' => [$from, 0]], Frame::heights($lab)), $lab->id);
    }

    public function save(array $layout, string $name, string $description, bool $asCopy, AuditLogger $audit): array
    {
        $this->resetErrorBag();
        $name = trim($name);
        validator(compact('name', 'description'), [
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], ['name' => 'template name'])->validate();

        $layout = Layout::normalize($layout, auth()->user()->lab_id);
        $current = $this->current;

        if ($current['builtin'] || $asCopy) {
            if ($asCopy && ! $current['builtin'] && Str::lower($name) === Str::lower($current['name'])) {
                $name = Str::limit($name, 72, '').' (copy)';
            }
            $template = ReportTemplate::create(['name' => $name, 'description' => $description ?: null, 'layout_json' => $layout]);
            $audit->log('report_template.created', $template, "Report template \"{$name}\" created");
            $this->dispatch('toast', message: "Saved as \"{$name}\".");

            return ['key' => (string) $template->id, 'navigate' => true, 'url' => route('lab.report-designer', ['template' => $template->id, 'preview' => $this->previewSessionId])];
        }

        $template = ReportTemplate::findOrFail($current['key']);
        $template->update(['name' => $name, 'description' => $description ?: null, 'layout_json' => $layout]);
        $audit->log('report_template.updated', $template, "Report template \"{$name}\" updated");
        unset($this->templates, $this->current);
        $this->dispatch('toast', message: 'Template saved.');

        return ['key' => (string) $template->id, 'navigate' => false];
    }

    public function newTemplate(AuditLogger $audit): void
    {
        $template = ReportTemplate::create(['name' => 'Untitled template', 'layout_json' => [...Layout::blank(), 'frame' => Frame::heights(auth()->user()->lab)]]);
        $audit->log('report_template.created', $template, 'Blank report template created');
        $this->redirectRoute('lab.report-designer', ['template' => $template->id], navigate: true);
    }

    public function duplicate(string $key, AuditLogger $audit): void
    {
        $source = $this->templates->firstWhere('key', $key) ?? abort(404);
        $template = ReportTemplate::create([
            'name' => Str::limit('Copy of '.$source['name'], 80, ''),
            'description' => $source['description'],
            'layout_json' => Layout::normalize($source['layout'], auth()->user()->lab_id),
        ]);
        $audit->log('report_template.created', $template, "Report template copied from \"{$source['name']}\"");
        $this->redirectRoute('lab.report-designer', ['template' => $template->id, 'preview' => $this->previewSessionId], navigate: true);
    }

    public function deleteTemplate(string $key, TemplateRepository $templates, AuditLogger $audit): void
    {
        abort_if(isset(BuiltInTemplates::all()[$key]), 403);
        $template = ReportTemplate::findOrFail($key);
        $lab = auth()->user()->lab;

        if ($templates->defaultKey($lab) === (string) $template->id) {
            $templates->setDefault($lab, TemplateRepository::DEFAULT);
        }

        $audit->log('report_template.deleted', $template, "Report template \"{$template->name}\" deleted");
        $template->delete();
        $this->redirectRoute('lab.report-designer', ['template' => 'audiogram'], navigate: true);
    }

    public function setDefault(string $key, TemplateRepository $templates): void
    {
        $templates->setDefault(auth()->user()->lab->refresh(), $key);
        unset($this->templates, $this->current);
        $this->dispatch('toast', message: 'Default template for printing updated.');
    }

    public function toggleFavourite(string $key, TemplateRepository $templates): void
    {
        $templates->toggleFavourite(auth()->user()->lab->refresh(), $key);
        unset($this->templates, $this->current);
    }

    public function updatedUpload(): void
    {
        $this->validate(['upload' => ['image', 'max:4096']], [], ['upload' => 'picture']);
        $quota = app(\App\Services\StorageQuota::class);
        $quota->ensureRoom(auth()->user()->lab, $this->upload, 'upload');
        $path = $this->upload->store('labs/'.auth()->user()->lab_id.'/report-assets', \App\Support\LabFiles::DISK);
        $quota->forget(auth()->user()->lab_id);
        $this->upload = null;
        $this->dispatch('designer-image', path: $path);
    }
}; ?>

@php
    $current = $this->current;
    $readOnly = $current['builtin'];
@endphp

<div class="oto-designer">
    <x-page-header title="Report designer" subtitle="Drag blocks onto the page, then resize and arrange them. Changes apply to printed reports and PDFs." />

    <div class="alert alert-info d-flex gap-2 align-items-start d-md-none" role="note">
        <i class="ri-computer-line fs-18 lh-1"></i>
        <div class="fs-13">The designer is <strong>view-only on phones</strong>. Open OtoCloud on a tablet or computer to edit templates.</div>
    </div>

    <div class="row g-4">
        {{-- Templates --}}
        <div class="col-xxl-2 col-xl-3">
            <div class="card mb-0">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <h6 class="mb-0 fw-semibold">Templates</h6>
                    <button type="button" class="btn btn-sm btn-primary" data-edit-only wire:click="newTemplate" title="New blank template"><i class="ri-add-line"></i></button>
                </div>
                @foreach (['Built-in' => $this->templates->where('builtin', true), 'My templates' => $this->templates->where('builtin', false)] as $heading => $list)
                    <div class="px-3 pt-3 pb-1 fs-11 text-uppercase text-muted fw-semibold">{{ $heading }}</div>
                    <div class="list-group list-group-flush">
                        @forelse ($list as $t)
                            <div wire:key="tpl-{{ $t['key'] }}" @class(['list-group-item d-flex align-items-center gap-2 py-2 px-3', 'active' => $t['key'] === $templateKey])>
                                <a href="{{ route('lab.report-designer', ['template' => $t['key'], 'preview' => $previewSessionId]) }}" wire:navigate
                                   class="flex-grow-1 text-reset text-truncate" title="{{ $t['description'] }}">{{ $t['name'] }}</a>
                                @if ($t['default'])
                                    <span class="badge bg-success-subtle text-success" title="Used by default when printing">Default</span>
                                @endif
                                <button type="button" class="btn btn-sm btn-link p-0 {{ $t['favourite'] ? 'text-warning' : 'text-muted' }}" wire:click="toggleFavourite('{{ $t['key'] }}')"
                                        title="{{ $t['favourite'] ? 'Remove from favourites' : 'Add to favourites' }}">
                                    <i class="{{ $t['favourite'] ? 'ri-star-fill' : 'ri-star-line' }}"></i>
                                </button>
                            </div>
                        @empty
                            <div class="list-group-item text-muted fs-13 px-3">None yet — duplicate a built-in template or start a blank one.</div>
                        @endforelse
                    </div>
                @endforeach
                <div class="card-body border-top d-grid gap-2" data-edit-only>
                    <button type="button" class="btn btn-sm btn-light" wire:click="duplicate('{{ $templateKey }}')"><i class="ri-file-copy-line me-1"></i>Duplicate this template</button>
                    @unless ($current['default'])
                        <button type="button" class="btn btn-sm btn-light" wire:click="setDefault('{{ $templateKey }}')"><i class="ri-checkbox-circle-line me-1"></i>Use by default</button>
                    @endunless
                    @unless ($readOnly)
                        <button type="button" class="btn btn-sm btn-light text-danger"
                                x-on:click="otoConfirm('Delete this template?', @js('"'.$current['name'].'" will be removed. Reports already printed are not affected.'), 'Delete').then(ok => ok && $wire.deleteTemplate(@js($templateKey)))">
                            <i class="ri-delete-bin-line me-1"></i>Delete template
                        </button>
                    @endunless
                </div>
            </div>
        </div>

        {{-- Designer (client-side editor) --}}
        <div class="col-xxl-10 col-xl-9" wire:ignore wire:key="designer-{{ $templateKey }}">
            <div x-data="reportDesigner(@js([
                    'layout' => Layout::refit(Layout::normalize($current['layout'], auth()->user()->lab_id), Frame::heights(auth()->user()->lab)),
                    'catalog' => BlockCatalog::all(),
                    'readOnly' => $readOnly,
                    'name' => $current['name'],
                    'description' => $current['description'],
                ]))"
                 x-on:designer-image.window="imageUploaded($event.detail.path)"
                 class="oto-designer-app">

                {{-- Toolbar --}}
                <div class="card mb-3">
                    <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                        <input type="text" x-model="name" x-on:input="dirty = true" maxlength="80" :disabled="readOnly"
                               class="form-control form-control-sm fw-semibold" style="max-width: 16rem" aria-label="Template name">
                        <template x-if="readOnly">
                            <span class="badge bg-info-subtle text-info">Built-in · read-only</span>
                        </template>
                        <span class="text-warning fs-12" x-show="dirty" x-cloak><i class="ri-edit-circle-line"></i> Unsaved</span>

                        <div class="vr mx-1" data-edit-only></div>
                        <div class="btn-group btn-group-sm" data-edit-only>
                            <button type="button" class="btn btn-light" x-on:click="undo()" :disabled="!history.length" title="Undo (Ctrl+Z)"><i class="ri-arrow-go-back-line"></i></button>
                            <button type="button" class="btn btn-light" x-on:click="redo()" :disabled="!future.length" title="Redo (Ctrl+Y)"><i class="ri-arrow-go-forward-line"></i></button>
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-light" x-on:click="setZoom(-0.1)" title="Zoom out"><i class="ri-zoom-out-line"></i></button>
                            <button type="button" class="btn btn-light" x-on:click="fit()" title="Fit to width"><span x-text="Math.round(zoom * 100) + '%'"></span></button>
                            <button type="button" class="btn btn-light" x-on:click="setZoom(0.1)" title="Zoom in"><i class="ri-zoom-in-line"></i></button>
                        </div>
                        <select class="form-select form-select-sm w-auto" data-edit-only x-model.number="snap" title="Snap to grid">
                            <option value="0">No snap</option>
                            <option value="1">Snap 1 mm</option>
                            <option value="2.5">Snap 2.5 mm</option>
                            <option value="5">Snap 5 mm</option>
                        </select>
                        <button type="button" class="btn btn-sm" data-edit-only :class="showGrid ? 'btn-secondary' : 'btn-light'" x-on:click="showGrid = !showGrid" title="Show grid"><i class="ri-grid-line"></i></button>
                        <button type="button" class="btn btn-sm btn-light" data-edit-only x-on:click="toggleOrientation()" :disabled="readOnly" title="Portrait / landscape">
                            <i class="ri-file-paper-2-line" :class="layout.orientation === 'landscape' && 'rotate-90'"></i>
                        </button>

                        <div class="form-check form-switch mb-0 fs-13" data-edit-only title="Print the header and footer from Lab settings on this template">
                            <input class="form-check-input" type="checkbox" id="designer-frame" :checked="!!layout.frame" :disabled="readOnly" x-on:change="toggleFrame($event.target)">
                            <label class="form-check-label" for="designer-frame">Header and footer</label>
                        </div>

                        <div class="ms-auto d-flex align-items-center gap-2">
                            <select class="form-select form-select-sm" style="max-width: 15rem" aria-label="Preview data"
                                    x-on:change="$wire.set('previewSessionId', Number($event.target.value) || null).then(() => refreshAll())">
                                <option value="">Preview: no data</option>
                                @foreach ($this->previewSessions as $s)
                                    <option value="{{ $s->id }}" @selected($s->id === $previewSessionId)>{{ $s->patient?->full_name }} · {{ $s->session_datetime->format('d/m/Y') }}</option>
                                @endforeach
                            </select>
                            @if ($previewSessionId && ! $readOnly)
                                <a class="btn btn-sm btn-light" target="_blank" rel="noopener" title="Print preview of the saved template"
                                   href="{{ route('lab.reports.preview', [$previewSessionId, 'template' => $templateKey]) }}"><i class="ri-printer-line"></i></a>
                            @endif
                            <template x-if="!locked">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-primary" x-on:click="save()" :disabled="saving" title="Save (Ctrl+S)">
                                        <span x-show="saving" class="spinner-border spinner-border-sm me-1"></span>Save
                                    </button>
                                    <button type="button" class="btn btn-outline-primary" x-on:click="save(true)" :disabled="saving">Save as copy</button>
                                </div>
                            </template>
                            <template x-if="readOnly">
                                <button type="button" class="btn btn-sm btn-primary" data-edit-only x-on:click="$wire.duplicate(@js($templateKey))"><i class="ri-file-copy-line me-1"></i>Duplicate to edit</button>
                            </template>
                        </div>
                    </div>
                    @error('name') <div class="px-3 pb-2 text-danger fs-12" role="alert">{{ $message }}</div> @enderror
                </div>

                <div class="row g-3">
                    {{-- Canvas --}}
                    <div class="col-lg-8 col-xxl-9">
                        <div class="oto-designer-viewport" x-ref="viewport" x-on:pointerdown.self="selectedId = null" tabindex="0" role="region" aria-label="Report page">
                            <div class="oto-designer-sizer" :style="`width:${pageSize[0] * scale}px;height:${pageSize[1] * scale}px`" x-on:pointerdown.self="selectedId = null">
                                <div class="oto-report oto-page oto-designer-page {{ \App\Charts\Ink::forLab(auth()->user()->lab) === \App\Charts\Ink::Black ? 'is-black' : '' }}" x-ref="page"
                                     :class="{ 'is-landscape': layout.orientation === 'landscape', 'show-grid': showGrid }"
                                     :style="`transform: scale(${zoom});`"
                                     x-on:dragover.prevent="$event.dataTransfer.dropEffect = 'copy'"
                                     x-on:drop.prevent="drop($event)"
                                     x-on:pointerdown.self="selectedId = null">
                                    <div class="oto-designer-frame" x-show="layout.frame" x-html="frameHtml" aria-hidden="true"></div>
                                    <div class="oto-designer-margin" aria-hidden="true"></div>
                                    <template x-for="block in page.blocks" :key="block.id">
                                        <div class="oto-rb oto-designer-block"
                                             :class="{ 'is-selected': selectedId === block.id, 'has-border': block.options.border, 'is-loading': loading[block.id] }"
                                             :style="blockStyle(block)"
                                             :title="label(block)"
                                             x-on:pointerdown="startMove($event, block)">
                                            <div class="oto-designer-content" x-html="html[block.id] ?? `<div class='r-placeholder'>${label(block)}</div>`"></div>
                                            <span class="oto-designer-tag" x-text="label(block)"></span>
                                            <template x-if="selectedId === block.id && !locked">
                                                <div>
                                                    <template x-for="h in ['n','s','e','w','ne','nw','se','sw']" :key="h">
                                                        <span class="oto-designer-handle" :class="'h-' + h" x-on:pointerdown="startResize($event, block, h)"></span>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        {{-- Pages --}}
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                            <template x-for="(p, i) in layout.pages" :key="i">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn" :class="i === pageIndex ? 'btn-primary' : 'btn-light'" x-on:click="goToPage(i)" x-text="'Page ' + (i + 1)"></button>
                                    <button type="button" class="btn btn-light text-danger" x-show="!locked && layout.pages.length > 1" x-on:click="removePage(i)" title="Delete page"><i class="ri-close-line"></i></button>
                                </div>
                            </template>
                            <button type="button" class="btn btn-sm btn-light" x-on:click="addPage()" x-show="!locked && layout.pages.length < 6"><i class="ri-add-line me-1"></i>Page</button>
                            <span class="ms-auto text-muted fs-12" data-edit-only>Drag to move · handles resize · arrows nudge (Shift = 5 mm) · Del removes · Ctrl+D duplicates</span>
                        </div>
                    </div>

                    {{-- Palette + properties --}}
                    <div class="col-lg-4 col-xxl-3" data-edit-only>
                        {{-- Properties of the selected block --}}
                        <template x-if="selected">
                            <div class="card mb-3 oto-designer-props">
                                <div class="card-header py-2 d-flex align-items-center gap-2">
                                    <h6 class="mb-0 fw-semibold flex-grow-1" x-text="label(selected)"></h6>
                                    <button type="button" class="btn btn-sm btn-light" x-on:click="duplicate()" :disabled="readOnly" title="Duplicate (Ctrl+D)"><i class="ri-file-copy-line"></i></button>
                                    <button type="button" class="btn btn-sm btn-light text-danger" x-on:click="remove()" :disabled="readOnly" title="Delete (Del)"><i class="ri-delete-bin-line"></i></button>
                                </div>
                                <div class="card-body">
                                    {{-- Geometry --}}
                                    <div class="row g-2 mb-3">
                                        <template x-for="key in ['x', 'y', 'w', 'h']" :key="key">
                                            <div class="col-3">
                                                <label class="form-label fs-11 text-muted mb-0 text-uppercase" :for="'geo-' + key" x-text="key + ' mm'"></label>
                                                <input type="number" step="0.5" class="form-control form-control-sm" :id="'geo-' + key" :aria-label="({ x: 'Left', y: 'Top', w: 'Width', h: 'Height' })[key] + ' in millimetres'" :value="selected[key]" :disabled="readOnly"
                                                       x-on:change="setGeometry(key, $event.target.value)">
                                            </div>
                                        </template>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mb-3" x-show="!readOnly">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-light" x-on:click="align('left')" title="Align left margin"><i class="ri-align-item-left-line"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="align('center')" title="Centre horizontally"><i class="ri-align-item-horizontal-center-line"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="align('right')" title="Align right margin"><i class="ri-align-item-right-line"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="align('full')" title="Full width"><i class="ri-expand-width-line"></i></button>
                                        </div>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-light" x-on:click="reorder('front')" title="Bring to front"><i class="ri-bring-to-front"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="reorder('back')" title="Send to back"><i class="ri-send-to-back"></i></button>
                                        </div>
                                        <select class="form-select form-select-sm w-auto" x-show="layout.pages.length > 1" x-on:change="moveToPage(Number($event.target.value)); $event.target.value = ''" aria-label="Move to page">
                                            <option value="">Move to…</option>
                                            <template x-for="(p, i) in layout.pages" :key="i">
                                                <option :value="i" x-text="'Page ' + (i + 1)" x-show="i !== pageIndex"></option>
                                            </template>
                                        </select>
                                    </div>

                                    {{-- Block options, generated from the catalog --}}
                                    <template x-for="[key, opt] in Object.entries(catalog[selected.type].options)" :key="selected.id + '-' + key">
                                        <div class="mb-3">
                                            <template x-if="opt.type === 'bool'">
                                                <div class="form-check form-switch mb-0">
                                                    <input class="form-check-input" type="checkbox" :id="'opt-' + key" :checked="!!selected.options[key]" :disabled="readOnly"
                                                           x-on:change="setOption(key, $event.target.checked); endEdit()">
                                                    <label class="form-check-label fs-13" :for="'opt-' + key" x-text="opt.label"></label>
                                                </div>
                                            </template>
                                            <template x-if="opt.type !== 'bool'">
                                                <label class="form-label fs-12 text-muted mb-1" x-text="opt.label"></label>
                                            </template>
                                            <template x-if="opt.type === 'text'">
                                                <input type="text" class="form-control form-control-sm" :value="selected.options[key] ?? ''" :disabled="readOnly" maxlength="200"
                                                       x-on:input="setOption(key, $event.target.value)" x-on:blur="endEdit()">
                                            </template>
                                            <template x-if="opt.type === 'textarea'">
                                                <textarea rows="4" class="form-control form-control-sm" :value="selected.options[key] ?? ''" :disabled="readOnly" maxlength="2000"
                                                          x-on:input="setOption(key, $event.target.value)" x-on:blur="endEdit()"></textarea>
                                            </template>
                                            <template x-if="opt.type === 'number'">
                                                <input type="number" class="form-control form-control-sm" :value="selected.options[key]" :min="opt.min" :max="opt.max" :step="opt.step ?? 1" :disabled="readOnly"
                                                       x-on:change="setOption(key, Number($event.target.value)); endEdit()">
                                            </template>
                                            <template x-if="opt.type === 'select'">
                                                <select class="form-select form-select-sm" :disabled="readOnly" x-on:change="setOption(key, $event.target.value); endEdit()">
                                                    <template x-for="[value, text] in Object.entries(opt.options)" :key="value">
                                                        <option :value="value" x-text="text" :selected="String(selected.options[key]) === value"></option>
                                                    </template>
                                                </select>
                                            </template>
                                            <template x-if="opt.type === 'color'">
                                                <input type="color" class="form-control form-control-sm form-control-color" :value="selected.options[key]" :disabled="readOnly"
                                                       x-on:change="setOption(key, $event.target.value); endEdit()">
                                            </template>
                                            <template x-if="opt.type === 'checks'">
                                                <div class="d-flex flex-wrap gap-1">
                                                    <template x-for="[value, text] in Object.entries(opt.options)" :key="value">
                                                        <button type="button" class="btn btn-sm" :disabled="readOnly"
                                                                :class="(selected.options[key] ?? []).includes(value) ? 'btn-primary' : 'btn-light'"
                                                                x-on:click="toggleCheck(key, value)" x-text="text"></button>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="opt.type === 'image'">
                                                <div>
                                                    <label class="btn btn-sm btn-light w-100" :class="readOnly && 'disabled'">
                                                        <i class="ri-upload-2-line me-1"></i><span x-text="selected.options[key] ? 'Replace picture' : 'Choose picture'"></span>
                                                        <input type="file" accept="image/*" class="d-none" wire:model="upload" :disabled="readOnly">
                                                    </label>
                                                    <div wire:loading wire:target="upload" class="fs-12 text-muted mt-1">Uploading…</div>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                    @error('upload') <div class="text-danger fs-12" role="alert">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </template>

                        {{-- Palette --}}
                        <div class="card mb-0 oto-designer-palette">
                            <div class="card-header py-2"><h6 class="mb-0 fw-semibold">Blocks</h6></div>
                            <div class="card-body p-2" x-data="{ open: 'general' }">
                                @foreach (BlockCatalog::palette() as $group)
                                    <div class="mb-1" wire:key="pal-{{ $group['key'] }}">
                                        <button type="button" class="btn btn-sm btn-light w-100 d-flex justify-content-between align-items-center"
                                                x-on:click="open = open === @js($group['key']) ? null : @js($group['key'])">
                                            <span class="fw-semibold">{{ $group['label'] }}</span>
                                            <span class="d-flex align-items-center gap-1 text-muted fs-12">{{ count($group['blocks']) }} <i class="ri-arrow-down-s-line" :class="open === @js($group['key']) && 'rotate-180'"></i></span>
                                        </button>
                                        <div x-show="open === @js($group['key'])" x-collapse>
                                            <div class="d-grid gap-1 py-2" style="grid-template-columns: 1fr 1fr">
                                                @foreach ($group['blocks'] as $item)
                                                    <button type="button" class="oto-palette-item" draggable="true" :disabled="readOnly"
                                                            x-on:dragstart="paletteDragStart($event, @js($item['type']))"
                                                            x-on:click="addBlock(@js($item['type']))"
                                                            title="Drag onto the page, or click to add">
                                                        <i class="{{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Report CSS for the canvas (same as print). --}}
    @include('reports.partials.styles')
    @include('reports.partials.frame-styles')
    @include('reports.partials.fonts', ['embed' => false])
    <style>{!! Fonts::faces(Fonts::used(Frame::forLab(auth()->user()->lab))) !!}</style>
</div>
