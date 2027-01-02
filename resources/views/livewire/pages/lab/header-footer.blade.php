<?php

use App\Models\AudiologySession;
use App\Models\Lab;
use App\Reports\ClinicalReport;
use App\Reports\Frame\Designs;
use App\Reports\Frame\Fonts;
use App\Reports\Frame\Frame;
use App\Reports\Frame\Icons;
use App\Reports\Frame\Qr;
use App\Reports\Frame\Renderer;
use App\Reports\Layout;
use App\Charts\Ink;
use App\Reports\ReportBuilder;
use App\Reports\ReportContext;
use App\Reports\TemplateRepository;
use App\Services\AuditLogger;
use App\Services\StorageQuota;
use App\Support\LabFiles;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout as PageLayout;
use Livewire\Attributes\Renderless;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/* Lab settings › Header & footer: the canvas on which a clinic designs what prints above and below its results. */
new #[PageLayout('layouts.app')] class extends Component {
    use WithFileUploads;

    public $picture;

    public function mount(): void
    {
        $this->sweep();
    }

    public function rendering($view): void
    {
        $view->title('Header & footer');
    }

    #[Computed]
    public function lab(): Lab
    {
        return Lab::findOrFail(auth()->user()->lab_id);
    }

    /** Everything the canvas needs to draw without asking the server. */
    public function config(): array
    {
        $lab = $this->lab;
        $width = Frame::paperWidth($lab);
        $frame = Frame::forWidth(Frame::normalize(Frame::forLab($lab), $lab->id), $width);
        $own = ['logo' => $lab->logo_path, 'signature' => $lab->signature_path, 'stamp' => $lab->setting('reports.stamp_path')];
        $files = array_filter([...$own, ...array_combine($f = Frame::files($frame), $f)], fn ($path) => $path && LabFiles::disk()->exists($path));

        return [
            'frame' => $frame,
            'paperHeight' => Layout::size('portrait', ClinicalReport::size($lab))[1],
            'ranges' => ['header' => Frame::HEADER_RANGE, 'footer' => Frame::FOOTER_RANGE],
            'maxTotal' => Frame::MAX_TOTAL,
            'fonts' => array_map(fn ($font) => $font[1], Fonts::ALL),
            'icons' => Icons::ALL,
            'pictures' => (object) array_map(fn ($path) => LabFiles::url($path), $files),
            'missing' => ['logo' => 'Your logo', 'signature' => 'Your signature', 'stamp' => 'Your stamp'],
            'tokens' => Frame::TOKENS,
            'values' => [...Renderer::values(ReportContext::blank($lab)), 'page' => '1', 'pages' => '3', ...($lab->setting('reports.signatory_name') ? [] : ['signatory' => 'Examiner'])],
            'designs' => array_map(fn ($d) => [...$d, 'frame' => Frame::normalize($d['frame'], $lab->id)], Designs::all($lab)),
        ];
    }

    #[Renderless]
    public function save(array $frame, AuditLogger $audit): bool
    {
        $lab = $this->lab;
        $settings = $lab->settings_json ?? [];
        data_set($settings, Frame::SETTING, Frame::normalize($frame, $lab->id));
        $lab->update(['settings_json' => $settings]);
        $audit->log('lab.header_footer', $lab, 'Header and footer of the reports changed');
        $this->dispatch('toast', message: 'Header and footer saved. They are on your reports now.');

        return true;
    }

    /** A picture that was just uploaded: kept for this lab, and described for the canvas. */
    #[Renderless]
    public function storePicture(): ?array
    {
        $this->validate(['picture' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:4096']]);
        $lab = $this->lab;
        $quota = app(StorageQuota::class);
        $quota->ensureRoom($lab, $this->picture, 'picture');
        [$w, $h] = getimagesize($this->picture->getRealPath()) ?: [1, 1];
        $path = $this->picture->storeAs("labs/{$lab->id}/branding", 'frame-'.$this->picture->hashName(), LabFiles::DISK);
        $quota->forget($lab);
        $this->picture = null;

        return ['path' => $path, 'url' => LabFiles::url($path), 'ratio' => round(max(0.05, min(20, $w / max(1, $h))), 4)];
    }

    #[Renderless]
    public function qr(string $value): ?array
    {
        return Qr::make(Qr::value(mb_substr(trim($value), 0, 300)));
    }

    /** The latest session with the design as it is on the canvas now, saved or not. */
    #[Renderless]
    public function preview(array $frame, ReportBuilder $builder, TemplateRepository $templates): string
    {
        $lab = $this->lab;
        $frame = Frame::normalize($frame, $lab->id);
        $session = AudiologySession::query()->whereHas('patient')->latest('session_datetime')->first();
        $html = $session
            ? $builder->html($session, $templates->find($lab, ClinicalReport::KEY), forPdf: true, paper: 'full', frame: $frame)
            : $builder->emptyPage($lab, $frame);

        return str_replace('</head>', '<style>html{background:#cfd4dc}body.oto-report{zoom:.92}.oto-page{margin:5mm auto;box-shadow:0 2px 14px rgba(0,0,0,.2)}</style></head>', $html);
    }

    /** Pictures that were put on the canvas but are not in the saved design, a day later. */
    private function sweep(): void
    {
        $lab = $this->lab;
        $used = Frame::files($lab->setting(Frame::SETTING));
        foreach (LabFiles::disk()->files("labs/{$lab->id}/branding") as $path) {
            if (str_starts_with(basename($path), 'frame-') && ! in_array($path, $used, true) && LabFiles::disk()->lastModified($path) < time() - 86400) {
                LabFiles::disk()->delete($path);
            }
        }
    }
}; ?>

<div>
    <x-page-header title="Lab settings" subtitle="What prints above and below your results: logos, titles, signature and contact details." />
    <x-settings-tabs active="lab.header-footer" />

    <div class="alert alert-info d-flex gap-2 align-items-start d-md-none" role="note">
        <i class="ri-computer-line fs-18 lh-1" aria-hidden="true"></i>
        <div class="fs-13">The canvas is <strong>view-only on phones</strong>. Open OtoCloud on a tablet or computer to change your header and footer.</div>
    </div>

    <div wire:ignore>
        <div class="oto-canvas" x-data="frameDesigner(@js($this->config()))">
            {{-- Toolbar --}}
            <div class="card mb-3">
                <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center gap-2">
                    <div class="btn-group btn-group-sm" data-edit-only>
                        <button type="button" class="btn btn-light" x-on:click="undo()" :disabled="!history.length && !editing" title="Undo (Ctrl+Z)" aria-label="Undo"><i class="ri-arrow-go-back-line"></i></button>
                        <button type="button" class="btn btn-light" x-on:click="redo()" :disabled="!future.length" title="Redo (Ctrl+Y)" aria-label="Redo"><i class="ri-arrow-go-forward-line"></i></button>
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-light" x-on:click="setZoom(-0.1)" title="Zoom out (Ctrl+wheel)" aria-label="Zoom out"><i class="ri-zoom-out-line"></i></button>
                        <button type="button" class="btn btn-light" x-on:click="fit()" title="Fit to width"><span x-text="Math.round(zoom * 100) + '%'"></span></button>
                        <button type="button" class="btn btn-light" x-on:click="setZoom(0.1)" title="Zoom in (Ctrl+wheel)" aria-label="Zoom in"><i class="ri-zoom-in-line"></i></button>
                    </div>
                    <div class="btn-group btn-group-sm" data-edit-only>
                        <button type="button" class="btn" :class="guides ? 'btn-primary' : 'btn-light'" :aria-pressed="guides" x-on:click="guides = !guides" title="Smart guide lines: items snap when they are level with others"><i class="ri-drag-move-2-line me-1"></i>Guides</button>
                        <button type="button" class="btn" :class="showGrid ? 'btn-primary' : 'btn-light'" :aria-pressed="showGrid" x-on:click="showGrid = !showGrid" title="Show a grid of 5 mm"><i class="ri-grid-line me-1"></i>Grid</button>
                    </div>
                    <select class="form-select form-select-sm w-auto" data-edit-only x-model.number="grid" aria-label="Steps while dragging">
                        <option value="0">Free</option><option value="1">1 mm</option><option value="2.5">2.5 mm</option><option value="5">5 mm</option>
                    </select>
                    <div class="vr" data-edit-only></div>
                    <div class="btn-group btn-group-sm" data-edit-only role="group" aria-label="Line up">
                        @foreach (['left' => ['Left', 'ri-align-item-left-line'], 'center' => ['Centre', 'ri-align-item-horizontal-center-line'], 'right' => ['Right', 'ri-align-item-right-line'], 'top' => ['Top', 'ri-align-item-top-line'], 'middle' => ['Middle', 'ri-align-item-vertical-center-line'], 'bottom' => ['Bottom', 'ri-align-item-bottom-line']] as $where => [$title, $icon])
                            <button type="button" class="btn btn-light" x-on:click="align('{{ $where }}')" :disabled="!movable.length" title="{{ $title }}: one item on the page, several with each other" aria-label="Line up: {{ $title }}"><i class="{{ $icon }}"></i></button>
                        @endforeach
                    </div>
                    <div class="btn-group btn-group-sm" data-edit-only>
                        <button type="button" class="btn btn-light" x-on:click="spread('x')" :disabled="movable.length < 3" title="Equal space between, side by side (3 or more)" aria-label="Equal space side by side"><i class="ri-layout-column-line"></i></button>
                        <button type="button" class="btn btn-light" x-on:click="spread('y')" :disabled="movable.length < 3" title="Equal space between, one below the other (3 or more)" aria-label="Equal space one below the other"><i class="ri-layout-row-line"></i></button>
                    </div>
                    <div class="btn-group btn-group-sm" data-edit-only>
                        <button type="button" class="btn btn-light" x-on:click="grouped ? ungroup() : group()" :disabled="selected.length < 2" :title="grouped ? 'Ungroup (Ctrl+Shift+G)' : 'Group (Ctrl+G)'"><i :class="grouped ? 'ri-link-unlink' : 'ri-link'"></i><span class="ms-1" x-text="grouped ? 'Ungroup' : 'Group'"></span></button>
                    </div>
                    <div class="ms-auto d-flex align-items-center gap-2">
                        <span class="text-warning-emphasis fs-12" x-show="dirty" x-cloak role="status"><i class="ri-edit-circle-line"></i> Not saved</span>
                        <button type="button" class="btn btn-sm btn-light" x-on:click="preview()"><i class="ri-eye-line me-1"></i>Preview</button>
                        <button type="button" class="btn btn-sm btn-primary" data-edit-only x-on:click="save()" :disabled="saving" title="Save (Ctrl+S)"><span x-show="saving" class="spinner-border spinner-border-sm me-1"></span>Save</button>
                    </div>
                </div>
            </div>

            <div class="oto-canvas-grid">
                {{-- What can be added --}}
                <div class="card mb-0 oto-canvas-side" data-edit-only>
                    <div class="card-header p-2">
                        <div class="btn-group btn-group-sm w-100" role="group" aria-label="Left panel">
                            <button type="button" class="btn" :class="panel === 'add' ? 'btn-primary' : 'btn-light'" :aria-pressed="panel === 'add'" x-on:click="panel = 'add'">Add</button>
                            <button type="button" class="btn" :class="panel === 'designs' ? 'btn-primary' : 'btn-light'" :aria-pressed="panel === 'designs'" x-on:click="panel = 'designs'">Ready designs</button>
                        </div>
                    </div>
                    <div class="card-body p-2" x-show="panel === 'add'">
                        @php
                            $add = fn (string $kind, ?string $arg = null) => 'x-on:click="add('.e(json_encode($kind)).', '.e(json_encode($arg)).')" x-on:dragstart="paletteDrag($event, '.e(json_encode($kind)).', '.e(json_encode($arg)).')" draggable="true" title="Drag onto the page, or click to add"';
                        @endphp
                        <div class="oto-canvas-heading">Text</div>
                        <div class="d-grid gap-1">
                            <button type="button" class="oto-palette-item" {!! $add('title') !!}><strong class="fs-16">Title</strong></button>
                            <button type="button" class="oto-palette-item" {!! $add('subtitle') !!}><strong>Subtitle</strong></button>
                            <button type="button" class="oto-palette-item" {!! $add('body') !!}><span>Description</span></button>
                        </div>
                        <div class="oto-canvas-heading">Clinic details <span class="fw-normal text-lowercase">(fill in by themselves)</span></div>
                        <div class="d-flex flex-wrap gap-1">
                            @foreach (Frame::TOKENS as $key => $label)
                                @continue($key === 'pages')
                                <button type="button" class="oto-palette-item" x-on:mousedown="editing && $event.preventDefault()" x-on:click="insertToken('{{ $key }}')" draggable="true" x-on:dragstart="paletteDrag($event, 'token', '{{ $key }}')" title="Drag onto the page, or click to add. While you type, it goes to the cursor.">{{ $label }}</button>
                            @endforeach
                        </div>
                        <div class="oto-canvas-heading">Pictures</div>
                        <div class="d-grid gap-1">
                            <label class="btn btn-sm btn-primary mb-0" :class="uploading && 'disabled'">
                                <span x-show="uploading" class="spinner-border spinner-border-sm me-1"></span><i class="ri-upload-2-line me-1" x-show="!uploading"></i>Upload pictures
                                <input type="file" class="visually-hidden" accept="image/png,image/jpeg,image/webp,image/gif" multiple x-on:change="addPictures(Array.from($event.target.files)); $event.target.value = ''">
                            </label>
                            <div class="d-flex flex-wrap gap-1">
                                @foreach (Frame::PICTURES as $key => $label)
                                    <button type="button" class="oto-palette-item" {!! $add('image', $key) !!}>{{ $label }}</button>
                                @endforeach
                            </div>
                            <div class="text-muted fs-12">You can also drop files from your computer onto the page, or paste a picture.</div>
                        </div>
                        <div class="oto-canvas-heading">Shapes</div>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button" class="oto-palette-item" {!! $add('line') !!}><i class="ri-subtract-line"></i>Line</button>
                            <button type="button" class="oto-palette-item" {!! $add('rect') !!}><i class="ri-checkbox-blank-line"></i>Box</button>
                            <button type="button" class="oto-palette-item" {!! $add('ellipse') !!}><i class="ri-checkbox-blank-circle-line"></i>Circle</button>
                            <button type="button" class="oto-palette-item" {!! $add('qr') !!}><i class="ri-qr-code-line"></i>QR code</button>
                        </div>
                        <div class="oto-canvas-heading">Icons</div>
                        <div class="oto-canvas-icons">
                            @foreach (Icons::ALL as $key => [$label, $path])
                                <button type="button" {!! str_replace('title="Drag onto the page, or click to add"', 'title="'.e($label).'" aria-label="'.e($label).'"', $add('icon', $key)) !!}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg></button>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-body p-2" x-show="panel === 'designs'" x-cloak>
                        <p class="text-muted fs-12 mb-2">Choose one to start from, filled in with your clinic's details. Everything can be changed.</p>
                        <div class="d-grid gap-2">
                            @foreach (Designs::all($this->lab) as $key => $design)
                                <button type="button" class="oto-canvas-design" x-on:click="useDesign('{{ $key }}')">
                                    <x-frame-thumb :frame="$design['frame']" :lab="$this->lab" :width="214" :gap="14" />
                                    <span>{{ $design['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- The page --}}
                <div class="oto-canvas-middle">
                    <div class="oto-canvas-view" x-ref="view" tabindex="0" role="region" aria-label="Header and footer on the page" x-on:wheel="wheel($event)">
                        <div class="oto-canvas-sizer" :style="`width:${w * scale}px;height:${pageHeight * scale}px`">
                            {{-- Rulers in centimetres --}}
                            <div class="oto-ruler is-top" :style="`--mm:${scale}px`" aria-hidden="true">
                                <template x-for="cm in Math.floor(w / 10)" :key="cm"><span :style="`left:${cm * 10 * scale}px`" x-text="cm"></span></template>
                            </div>
                            <template x-for="band in ['header', 'footer']" :key="band">
                                <div class="oto-ruler is-left" :style="`--mm:${scale}px;top:${bandTop(band) * scale}px;height:${heights[band] * scale}px`" aria-hidden="true">
                                    <template x-for="cm in Math.floor(heights[band] / 10)" :key="cm"><span :style="`top:${cm * 10 * scale}px`" x-text="cm"></span></template>
                                </div>
                            </template>

                            <div class="oto-canvas-page" x-ref="page" :style="`width:${w}mm;height:${pageHeight}mm;transform:scale(${zoom})`"
                                 x-on:pointerdown.self="grabPage($event)"
                                 x-on:dragover.prevent="$event.dataTransfer.dropEffect = 'copy'" x-on:drop.prevent="drop($event)">
                                <div class="oto-canvas-results" :style="`top:${heights.header}mm;height:${gap}mm`" x-on:pointerdown="grabPage($event)">
                                    <div><strong>Your results print here</strong><br><span x-text="`${Math.round((paperHeight - heights.header - heights.footer) * 10) / 10} mm high`"></span></div>
                                </div>
                                <template x-for="band in ['header', 'footer']" :key="band">
                                    <div class="oto-canvas-band" :class="showGrid && 'show-grid'" :style="`top:${bandTop(band)}mm;height:${heights[band]}mm`" x-on:pointerdown="grabPage($event)"></div>
                                </template>
                                <template x-for="i in items" :key="i.id">
                                    <div class="fr-item oto-canvas-item" :class="[`fr-${i.type}`, i.locked && 'is-locked', editing === i.id && 'is-editing']" :style="itemStyle(i)" :data-item="i.id"
                                         x-on:pointerdown="grab($event, i)" x-on:dblclick="startEditing(i)">
                                        <template x-if="editing !== i.id"><div class="oto-canvas-inside" x-html="html(i)"></div></template>
                                        <template x-if="editing === i.id">
                                            <div class="fr-words" contenteditable="true" spellcheck="false" role="textbox" aria-multiline="true" aria-label="Text" :style="wordsStyle(i)"
                                                 x-init="$nextTick(() => openEditor($el, i))" x-on:input="typed()" x-on:pointerdown.stop x-on:drop.prevent></div>
                                        </template>
                                    </div>
                                </template>
                            </div>

                            {{-- Frames, handles and guide lines: same thickness at any zoom --}}
                            <div class="oto-canvas-over">
                                <template x-for="band in ['header', 'footer']" :key="band">
                                    <div class="oto-canvas-edge" :class="'is-' + band" :style="`top:${(band === 'header' ? heights.header : bandTop('footer')) * scale}px`" x-on:pointerdown="grabEdge($event, band)"
                                         :title="`Drag to change the height of the ${band}`"><span x-text="`${band === 'header' ? 'Header' : 'Footer'} ${heights[band]} mm`"></span></div>
                                </template>
                                <template x-for="i in selected" :key="i.id">
                                    <div class="oto-canvas-frame" :class="[i.locked && 'is-locked', editing === i.id && 'is-editing']" :style="boxStyle(i)">
                                        <template x-if="one && handles.length">
                                            <div>
                                                <template x-for="h in handles" :key="h"><span class="oto-canvas-handle" :class="'h-' + h" x-on:pointerdown="grabHandle($event, h)"></span></template>
                                                <span class="oto-canvas-turn" title="Turn (Shift: steps of 15°)" x-on:pointerdown="grabHandle($event, 'turn')"><i class="ri-restart-line"></i></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-for="x in lines.x" :key="'x' + x"><div class="oto-canvas-guide is-x" :style="`left:${x * scale}px`"></div></template>
                                <template x-for="y in lines.y" :key="'y' + y"><div class="oto-canvas-guide is-y" :style="`top:${y * scale}px`"></div></template>
                                <template x-if="marquee"><div class="oto-canvas-marquee" :style="`left:${marquee.x * scale}px;top:${marquee.y * scale}px;width:${marquee.w * scale}px;height:${marquee.h * scale}px`"></div></template>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 fs-12 text-muted">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="canvas-whole" x-model="whole">
                            <label class="form-check-label" for="canvas-whole">Show the whole page</label>
                        </div>
                        <span class="ms-auto" data-edit-only x-show="!hint">Double-click text to type · Shift+click selects several · Alt+drag copies · arrows move 1 mm · Ctrl while dragging: no snapping</span>
                        <span class="ms-auto fw-semibold text-body" x-show="hint" x-text="hint"></span>
                    </div>
                </div>

                {{-- The chosen item, and the layers --}}
                <div class="oto-canvas-side is-right" data-edit-only>
                    <div class="card mb-3">
                        <div class="card-body p-3">
                            <template x-if="!selected.length">
                                <div>
                                    <h6 class="fw-semibold mb-2">Paper</h6>
                                    <div class="row g-2">
                                        <template x-for="band in ['header', 'footer']" :key="band">
                                            <div class="col-6">
                                                <label class="form-label fs-12 mb-1" :for="'height-' + band" x-text="band === 'header' ? 'Header height' : 'Footer height'"></label>
                                                <div class="input-group input-group-sm">
                                                    <input type="number" class="form-control" :id="'height-' + band" :min="ranges[band][0]" :max="ranges[band][1]" step="0.5" :value="heights[band]" x-on:change="step(() => setHeight(band, $event.target.value)); $event.target.value = heights[band]">
                                                    <span class="input-group-text">mm</span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                    <p class="text-muted fs-12 mt-2 mb-0">Click something on the page to change it, or drag something new onto it.</p>
                                    @if (Ink::forLab($this->lab) === Ink::Black)
                                        <p class="text-muted fs-12 mt-2 mb-0"><i class="ri-contrast-2-line me-1" aria-hidden="true"></i>Your clinic prints in black and white (Lab settings), so colours come out black or grey. See Preview.</p>
                                    @endif
                                </div>
                            </template>

                            <template x-if="selected.length">
                                <div>
                                    <div class="d-flex align-items-center gap-1 mb-2">
                                        <h6 class="fw-semibold mb-0 flex-grow-1 text-truncate" x-text="one ? label(one) : `${selected.length} items`"></h6>
                                        <button type="button" class="btn btn-sm btn-light" x-on:click="toggle(null, 'locked')" :title="selected.every(i => i.locked) ? 'Unlock' : 'Lock: cannot be moved by mistake'" aria-label="Lock or unlock"><i :class="selected.every(i => i.locked) ? 'ri-lock-line' : 'ri-lock-unlock-line'"></i></button>
                                        <button type="button" class="btn btn-sm btn-light" x-on:click="duplicate()" title="Copy (Ctrl+D)" aria-label="Copy"><i class="ri-file-copy-line"></i></button>
                                        <button type="button" class="btn btn-sm btn-light text-danger" x-on:click="remove()" :disabled="!movable.length" title="Delete (Del)" aria-label="Delete"><i class="ri-delete-bin-line"></i></button>
                                    </div>

                                    {{-- Text --}}
                                    <template x-if="texts.length">
                                        <div class="oto-canvas-props">
                                            <div class="fs-12 text-muted mb-1" x-text="chosen ? 'For the chosen words' : (editing ? 'Choose words to change only those' : 'For the whole text')"></div>
                                            <div class="d-flex gap-1 mb-1">
                                                <select class="form-select form-select-sm" aria-label="Font" x-on:change="setText({ f: $event.target.value })">
                                                    <option value="" disabled :selected="!look.f">Several</option>
                                                    @foreach (Fonts::ALL as $key => [$label])
                                                        <option value="{{ $key }}" :selected="look.f === '{{ $key }}'">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="number" class="form-control form-control-sm" style="width:4.6rem" min="4" max="72" step="0.5" aria-label="Font size (pt)" title="Font size (pt)" :value="look.s" placeholder="–"
                                                       x-on:change="Number($event.target.value) >= 4 && setText({ s: Math.min(72, Number($event.target.value)) })">
                                            </div>
                                            <div class="d-flex flex-wrap gap-1 mb-2" x-on:mousedown.prevent>
                                                <div class="btn-group btn-group-sm">
                                                    @foreach (['b' => ['Bold', 'ri-bold'], 'i' => ['Italic', 'ri-italic'], 'u' => ['Underlined', 'ri-underline']] as $key => [$title, $icon])
                                                        <button type="button" class="btn" :class="look.{{ $key }} ? 'btn-primary' : 'btn-light'" :aria-pressed="!!look.{{ $key }}" x-on:click="toggleText('{{ $key }}')" title="{{ $title }} (Ctrl+{{ strtoupper($key) }})" aria-label="{{ $title }}"><i class="{{ $icon }}"></i></button>
                                                    @endforeach
                                                </div>
                                                <div class="btn-group btn-group-sm">
                                                    @foreach (['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'] as $key => $title)
                                                        <button type="button" class="btn" :class="look.align === '{{ $key }}' ? 'btn-primary' : 'btn-light'" :aria-pressed="look.align === '{{ $key }}'" x-on:click="setAlign('{{ $key }}')" title="Text {{ strtolower($title) }}" aria-label="Text {{ strtolower($title) }}"><i class="ri-align-{{ $key }}"></i></button>
                                                    @endforeach
                                                </div>
                                            </div>
                                            <div class="oto-canvas-colours" x-on:mousedown="$event.target.tagName !== 'INPUT' && $event.preventDefault()">
                                                <template x-for="c in colours" :key="c"><button type="button" :style="`background:${c}`" :class="look.c === c && 'is-on'" x-on:click="setText({ c })" :title="c" :aria-label="'Colour ' + c"></button></template>
                                                <input type="color" :value="look.c ?? '#000000'" x-on:change="setText({ c: $event.target.value })" title="Another colour" aria-label="Another colour">
                                            </div>
                                            <label class="form-label fs-12 mt-2 mb-0 d-flex justify-content-between" for="c-line"><span>Space between lines</span><span x-text="look.line"></span></label>
                                            <input type="range" class="form-range" id="c-line" min="0.8" max="2.5" step="0.05" :value="look.line" x-on:input="set('line', Number($event.target.value)); $nextTick(() => texts.forEach(i => measure(i.id)))" x-on:change="endEdit()">
                                        </div>
                                    </template>

                                    {{-- Picture --}}
                                    <template x-if="one?.type === 'image' && !one.locked">
                                        <div class="oto-canvas-props">
                                            <div class="d-flex flex-wrap gap-1 mb-2">
                                                <label class="btn btn-sm btn-light mb-0"><i class="ri-upload-2-line me-1"></i><span x-text="isOwnPicture(one) ? 'Replace' : 'Use another picture'"></span><input type="file" class="visually-hidden" accept="image/png,image/jpeg,image/webp,image/gif" x-on:change="replacePicture(Array.from($event.target.files)); $event.target.value = ''"></label>
                                                <button type="button" class="btn btn-sm btn-light" x-on:click="step(() => one.flip = !one.flip)"><i class="ri-flip-horizontal-line me-1"></i>Mirror</button>
                                                <button type="button" class="btn btn-sm btn-light" x-show="isOwnPicture(one) && one.crop.some(c => c > 0)" x-on:click="uncrop()"><i class="ri-crop-line me-1"></i>Undo crop</button>
                                            </div>
                                            <p class="fs-12 text-muted mb-2" x-show="isOwnPicture(one)">Drag a side to crop, a corner to change the size.</p>
                                            <p class="fs-12 text-muted mb-2" x-show="env.missing[one.src]">This is the picture from Lab settings, Clinic &amp; reports. Replace it there, and it changes here too.</p>
                                            <label class="form-label fs-12 mb-0 d-flex justify-content-between" for="c-radius"><span>Round corners</span><span x-text="one.radius + ' mm'"></span></label>
                                            <input type="range" class="form-range" id="c-radius" min="0" max="30" step="0.5" :value="one.radius" x-on:input="set('radius', Number($event.target.value))" x-on:change="endEdit()">
                                        </div>
                                    </template>

                                    {{-- Box and circle --}}
                                    <template x-if="one && ['rect', 'ellipse'].includes(one.type) && !one.locked">
                                        <div class="oto-canvas-props">
                                            <div class="fs-12 mb-1">Fill</div>
                                            <div class="oto-canvas-colours">
                                                <button type="button" class="is-none" :class="!one.fill && 'is-on'" x-on:click="step(() => one.fill = null)" title="No fill" aria-label="No fill"></button>
                                                <template x-for="c in colours" :key="c"><button type="button" :style="`background:${c}`" :class="one.fill === c && 'is-on'" x-on:click="step(() => one.fill = c)" :title="c" :aria-label="'Fill ' + c"></button></template>
                                                <input type="color" :value="one.fill ?? '#ffffff'" x-on:input="set('fill', $event.target.value)" x-on:change="endEdit()" title="Another colour" aria-label="Another fill colour">
                                            </div>
                                            <div class="fs-12 mt-2 mb-1">Border</div>
                                            <div class="oto-canvas-colours">
                                                <button type="button" class="is-none" :class="!one.stroke && 'is-on'" x-on:click="step(() => one.stroke = null)" title="No border" aria-label="No border"></button>
                                                <template x-for="c in colours" :key="c"><button type="button" :style="`background:${c}`" :class="one.stroke === c && 'is-on'" x-on:click="step(() => one.stroke = c)" :title="c" :aria-label="'Border ' + c"></button></template>
                                                <input type="color" :value="one.stroke ?? '#000000'" x-on:input="set('stroke', $event.target.value)" x-on:change="endEdit()" title="Another colour" aria-label="Another border colour">
                                            </div>
                                            <template x-if="one.type === 'rect'">
                                                <div class="mt-2">
                                                    <label class="form-label fs-12 mb-0 d-flex justify-content-between" for="c-corner"><span>Round corners</span><span x-text="one.radius + ' mm'"></span></label>
                                                    <input type="range" class="form-range" id="c-corner" min="0" max="30" step="0.5" :value="one.radius" x-on:input="set('radius', Number($event.target.value))" x-on:change="endEdit()">
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    {{-- Line, icon, QR code: one colour --}}
                                    <template x-if="one && ['line', 'icon', 'qr'].includes(one.type) && !one.locked">
                                        <div class="oto-canvas-props">
                                            <template x-if="one.type === 'qr'">
                                                <div class="mb-2">
                                                    <label class="form-label fs-12 mb-1" for="c-qr">Web address, phone number or text</label>
                                                    <input type="text" class="form-control form-control-sm" id="c-qr" maxlength="300" placeholder="e.g. www.your-clinic.com" :value="one.value" x-on:input="setQr($event.target.value)" x-on:change="endEdit()">
                                                </div>
                                            </template>
                                            <div class="oto-canvas-colours">
                                                <template x-for="c in colours" :key="c"><button type="button" :style="`background:${c}`" :class="one.color === c && 'is-on'" x-on:click="step(() => one.color = c)" :title="c" :aria-label="'Colour ' + c"></button></template>
                                                <input type="color" :value="one.color" x-on:input="set('color', $event.target.value)" x-on:change="endEdit()" title="Another colour" aria-label="Another colour">
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="one && ['line', 'rect', 'ellipse'].includes(one.type) && !one.locked && (one.type === 'line' || one.stroke)">
                                        <div class="oto-canvas-props d-flex gap-2">
                                            <div class="flex-fill"><label class="form-label fs-12 mb-1" for="c-sw">Thickness (mm)</label>
                                                <input type="number" class="form-control form-control-sm" id="c-sw" min="0.1" max="5" step="0.1" :value="one.sw" x-on:change="Number($event.target.value) > 0 && step(() => one.sw = Math.min(5, Number($event.target.value)))"></div>
                                            <div class="flex-fill"><label class="form-label fs-12 mb-1" for="c-dash">Style</label>
                                                <select class="form-select form-select-sm" id="c-dash" x-on:change="step(() => one.dash = $event.target.value)">
                                                    @foreach (['solid' => 'Solid', 'dashed' => 'Dashed', 'dotted' => 'Dotted'] as $value => $label)
                                                        <option value="{{ $value }}" :selected="one.dash === '{{ $value }}'">{{ $label }}</option>
                                                    @endforeach
                                                </select></div>
                                        </div>
                                    </template>

                                    {{-- Size and place --}}
                                    <template x-if="one">
                                        <div class="oto-canvas-props row g-2">
                                            @foreach (['x' => 'Left', 'y' => 'Top', 'w' => 'Width', 'h' => 'Height', 'rot' => 'Turned'] as $key => $label)
                                                <div class="col-4">
                                                    <label class="form-label fs-12 mb-0" for="c-{{ $key }}">{{ $label }} <span class="text-muted">{{ $key === 'rot' ? '°' : 'mm' }}</span></label>
                                                    <input type="number" class="form-control form-control-sm" id="c-{{ $key }}" step="{{ $key === 'rot' ? 1 : 0.5 }}" :value="Math.round((one.{{ $key }} ?? 0) * 10) / 10"
                                                           :disabled="one.locked{{ $key === 'h' ? " || one.type === 'text' || one.type === 'line'" : '' }}" x-on:change="setGeometry('{{ $key }}', $event.target.value)">
                                                </div>
                                            @endforeach
                                        </div>
                                    </template>
                                    <div class="oto-canvas-props" x-show="movable.length">
                                        <label class="form-label fs-12 mb-0 d-flex justify-content-between" for="c-op"><span>Visible</span><span x-text="Math.round((selected[0]?.op ?? 1) * 100) + '%'"></span></label>
                                        <input type="range" class="form-range" id="c-op" min="0.05" max="1" step="0.05" :value="selected[0]?.op ?? 1" x-on:input="set('op', Number($event.target.value))" x-on:change="endEdit()">
                                        <div class="btn-group btn-group-sm w-100">
                                            <button type="button" class="btn btn-light" x-on:click="reorder(Infinity)" title="To the front" aria-label="To the front"><i class="ri-bring-to-front"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="reorder(1)" title="One layer up (Ctrl+])" aria-label="One layer up"><i class="ri-bring-forward"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="reorder(-1)" title="One layer down (Ctrl+[)" aria-label="One layer down"><i class="ri-send-backward"></i></button>
                                            <button type="button" class="btn btn-light" x-on:click="reorder(-Infinity)" title="To the back" aria-label="To the back"><i class="ri-send-to-back"></i></button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="card mb-0">
                        <div class="card-header py-2"><h6 class="mb-0 fw-semibold">Layers</h6></div>
                        <div class="card-body p-2 oto-canvas-layers">
                            <template x-for="band in ['header', 'footer']" :key="band">
                                <div>
                                    <div class="oto-canvas-heading" x-text="band"></div>
                                    <template x-for="i in layers(band)" :key="i.id">
                                        <div class="oto-canvas-layer" :class="[sel.includes(i.id) && 'is-on', i.hidden && 'is-hidden', i.g && 'is-grouped']" draggable="true"
                                             x-on:dragstart="layerDrag = i.id; $event.dataTransfer.effectAllowed = 'move'" x-on:dragover.prevent x-on:drop.prevent="layerDrop(i)">
                                            <i :class="iconOf[i.type]" aria-hidden="true"></i>
                                            <button type="button" class="oto-canvas-name" x-on:click="select($event.shiftKey || $event.ctrlKey ? [...sel, i.id] : i.id)" x-on:dblclick="$el.nextElementSibling.hidden = false; $el.hidden = true; $el.nextElementSibling.focus()" x-text="label(i)" title="Double-click to rename, drag to change the order"></button>
                                            <input type="text" class="form-control form-control-sm" hidden maxlength="40" aria-label="Name of this layer" :value="label(i)"
                                                   x-on:keydown.enter="$el.blur()" x-on:blur="rename(i, $el.value); $el.hidden = true; $el.previousElementSibling.hidden = false">
                                            <button type="button" x-on:click="toggle(i, 'locked')" :title="i.locked ? 'Unlock' : 'Lock'" :aria-label="i.locked ? 'Unlock' : 'Lock'" :class="i.locked && 'is-set'"><i :class="i.locked ? 'ri-lock-line' : 'ri-lock-unlock-line'"></i></button>
                                            <button type="button" x-on:click="toggle(i, 'hidden')" :title="i.hidden ? 'Show' : 'Hide: is not printed'" :aria-label="i.hidden ? 'Show' : 'Hide'" :class="i.hidden && 'is-set'"><i :class="i.hidden ? 'ri-eye-off-line' : 'ri-eye-line'"></i></button>
                                        </div>
                                    </template>
                                    <div class="text-muted fs-12 px-1" x-show="!layers(band).length">Empty</div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Preview --}}
            <template x-teleport="body">
                <div class="oto-canvas-preview" x-show="previewing" x-cloak x-transition.opacity x-on:keydown.escape.window="previewing = false" x-on:click.self="previewing = false" role="dialog" aria-modal="true" aria-label="Preview of a report">
                    <div>
                        <div class="d-flex align-items-center gap-2 p-2 px-3">
                            <strong class="flex-grow-1">Preview: your latest report with this header and footer</strong>
                            <button type="button" class="btn btn-sm btn-light" x-on:click="previewing = false"><i class="ri-close-line me-1"></i>Close</button>
                        </div>
                        <div class="oto-canvas-waiting" x-show="!previewHtml"><span class="spinner-border"></span></div>
                        <iframe x-show="previewHtml" :srcdoc="previewHtml" title="Report" sandbox="allow-scripts"></iframe>
                    </div>
                </div>
            </template>
        </div>
    </div>

    @include('reports.partials.frame-styles')
    @include('reports.partials.fonts', ['embed' => false])
    <style>{!! Fonts::faces(array_keys(Fonts::ALL)) !!}</style>
</div>
