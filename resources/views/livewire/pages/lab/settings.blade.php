<?php

use App\Charts\Ink;
use App\Enums\HearingScale;
use App\Models\Lab;
use App\Reports\ClinicalReport;
use App\Reports\TemplateRepository;
use App\Services\AuditLogger;
use App\Support\ClientOptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/* Lab settings: letterhead, logo, signature / stamp and report defaults. */
new #[Layout('layouts.app')] class extends Component {
    use WithFileUploads;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $city = '';

    public string $signatory_name = '';

    public string $signatory_title = '';

    public string $default_template = '';

    public string $paper_size = 'letter';

    public string $ink = 'colour';

    public string $letterhead_top = '';

    public string $letterhead_bottom = '';

    public string $categories = '';

    public string $hearing_scale = 'clinic';

    public $logo;

    public $signature;

    public $stamp;

    public function mount(TemplateRepository $templates): void
    {
        $lab = $this->lab;
        $this->fill([
            'name' => $lab->name,
            'phone' => (string) $lab->phone,
            'email' => (string) $lab->email,
            'address' => (string) $lab->address,
            'city' => (string) $lab->city,
            'signatory_name' => (string) $lab->setting('reports.signatory_name'),
            'signatory_title' => (string) $lab->setting('reports.signatory_title'),
            'default_template' => $templates->defaultKey($lab),
            'paper_size' => ClinicalReport::size($lab),
            'ink' => Ink::forLab($lab)->value,
            'letterhead_top' => (string) $lab->setting('reports.letterhead_top', ClinicalReport::LETTERHEAD_TOP),
            'letterhead_bottom' => (string) $lab->setting('reports.letterhead_bottom', ClinicalReport::LETTERHEAD_BOTTOM),
            'categories' => implode("\n", ClientOptions::categories($lab)),
            'hearing_scale' => HearingScale::forLab($lab)->value,
        ]);
    }

    public function rendering($view): void
    {
        $view->title('Lab settings');
    }

    #[Computed]
    public function lab(): Lab
    {
        return Lab::findOrFail(auth()->user()->lab_id);
    }

    #[Computed]
    public function templates()
    {
        return app(TemplateRepository::class)->forLab($this->lab);
    }

    public function save(AuditLogger $audit): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'signatory_name' => ['nullable', 'string', 'max:80'],
            'signatory_title' => ['nullable', 'string', 'max:80'],
            'default_template' => ['required', 'string'],
            'paper_size' => ['required', Rule::in(array_keys(ClinicalReport::SIZES))],
            'ink' => ['required', Rule::enum(Ink::class)],
            'letterhead_top' => ['required', 'numeric', 'between:5,70'],
            'letterhead_bottom' => ['required', 'numeric', 'between:5,90'],
            'categories' => ['nullable', 'string', 'max:2000'],
            'hearing_scale' => ['required', Rule::enum(HearingScale::class)],
        ], [], ['default_template' => 'default template', 'hearing_scale' => 'hearing-loss scale', 'paper_size' => 'paper size', 'ink' => 'printing', 'letterhead_top' => 'header space', 'letterhead_bottom' => 'footer space']);

        if (! $this->templates->firstWhere('key', $data['default_template'])) {
            $this->addError('default_template', 'Choose one of your templates.');

            return;
        }

        $free = \App\Reports\Layout::size('portrait', $data['paper_size'])[1] - $data['letterhead_top'] - $data['letterhead_bottom'];
        if ($free < ClinicalReport::MIN_CONTENT) {
            $this->addError('letterhead_bottom', 'Header and footer space leave only '.floor($free).' mm for the results. At least '.ClinicalReport::MIN_CONTENT.' mm is needed.');

            return;
        }

        $categories = collect(preg_split('/\R/', $data['categories']))
            ->map(fn ($c) => trim($c))->filter()->unique()->take(40)->values()->all();

        $lab = $this->lab;
        $settings = $lab->settings_json ?? [];
        data_set($settings, 'reports.signatory_name', $data['signatory_name'] ?: null);
        data_set($settings, 'reports.signatory_title', $data['signatory_title'] ?: null);
        data_set($settings, 'reports.default_template', $data['default_template']);
        data_set($settings, 'reports.paper_size', $data['paper_size']);
        data_set($settings, 'reports.ink', $data['ink']);
        data_set($settings, 'reports.letterhead_top', (float) $data['letterhead_top']);
        data_set($settings, 'reports.letterhead_bottom', (float) $data['letterhead_bottom']);
        $settings['client_categories'] = $categories;
        data_set($settings, 'audiogram.hearing_scale', $data['hearing_scale']);

        $lab->update([
            'name' => $data['name'],
            'phone' => $data['phone'] ?: null,
            'email' => $data['email'] ? mb_strtolower($data['email']) : null,
            'address' => $data['address'] ?: null,
            'city' => $data['city'] ?: null,
            'settings_json' => $settings,
        ]);

        $audit->log('lab.settings_updated', $lab, 'Lab settings updated');
        unset($this->lab, $this->templates);
        $this->dispatch('toast', message: 'Settings saved.');
    }

    public function updatedLogo(): void
    {
        $this->storeImage('logo', 'logo_path');
    }

    public function updatedSignature(): void
    {
        $this->storeImage('signature', 'signature_path');
    }

    public function updatedStamp(): void
    {
        $this->storeImage('stamp', 'reports.stamp_path');
    }

    public function removeImage(string $kind, AuditLogger $audit): void
    {
        $lab = $this->lab;
        $path = $this->imagePath($kind);
        abort_unless($path !== false, 400);

        if ($path) {
            \App\Support\LabFiles::disk()->delete($path);
        }
        $this->writeImagePath($kind === 'stamp' ? 'reports.stamp_path' : $kind.'_path', null);
        $audit->log('lab.image_removed', $lab, ucfirst($kind).' removed');
        unset($this->lab);
    }

    /** Current path for logo / signature / stamp, or false for an unknown kind. */
    public function imagePath(string $kind): string|null|false
    {
        return match ($kind) {
            'logo' => $this->lab->logo_path,
            'signature' => $this->lab->signature_path,
            'stamp' => $this->lab->setting('reports.stamp_path'),
            default => false,
        };
    }

    private function storeImage(string $property, string $target): void
    {
        $this->validate([$property => ['image', 'max:2048']]);
        app(\App\Services\StorageQuota::class)->ensureRoom($this->lab, $this->{$property}, $property);

        if ($old = $this->imagePath($property)) {
            \App\Support\LabFiles::disk()->delete($old);
        }

        $path = $this->{$property}->store('labs/'.$this->lab->id.'/branding', \App\Support\LabFiles::DISK);
        $this->writeImagePath($target, $path);
        app(\App\Services\StorageQuota::class)->forget($this->lab->id);
        $this->{$property} = null;
        app(AuditLogger::class)->log('lab.image_uploaded', $this->lab, ucfirst($property).' uploaded');
        unset($this->lab);
        $this->dispatch('toast', message: ucfirst($property).' updated.');
    }

    private function writeImagePath(string $target, ?string $path): void
    {
        $lab = $this->lab;

        if (str_starts_with($target, 'reports.')) {
            $settings = $lab->settings_json ?? [];
            data_set($settings, $target, $path);
            $lab->update(['settings_json' => $settings]);
        } else {
            $lab->update([$target => $path]);
        }
    }
}; ?>

<div>
    <x-page-header title="Lab settings" subtitle="Letterhead, signature and defaults used on printed reports and PDFs." />
    <x-settings-tabs active="lab.settings" />

    <div class="row g-4">
        <div class="col-xl-7">
            <form wire:submit="save" class="card mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Clinic details</h5></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="s-name">Clinic name <span class="text-danger">*</span></label>
                            <input id="s-name" type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="s-code">Lab code</label>
                            <input id="s-code" type="text" value="{{ $this->lab->code }}" class="form-control" disabled>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="s-address">Address</label>
                            <input id="s-address" type="text" wire:model="address" class="form-control @error('address') is-invalid @enderror">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="s-city">City</label>
                            <input id="s-city" type="text" wire:model="city" class="form-control @error('city') is-invalid @enderror">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="s-phone">Phone</label>
                            <input id="s-phone" type="text" wire:model="phone" class="form-control @error('phone') is-invalid @enderror">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="s-email">Email</label>
                            <input id="s-email" type="email" wire:model="email" class="form-control @error('email') is-invalid @enderror">
                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <hr class="my-4">
                    <h6 class="fw-semibold mb-3">Reports</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="s-signatory">Signatory name</label>
                            <input id="s-signatory" type="text" wire:model="signatory_name" class="form-control" placeholder="Defaults to the session's examiner">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="s-signatory-title">Signatory title</label>
                            <input id="s-signatory-title" type="text" wire:model="signatory_title" class="form-control" placeholder="e.g. Clinical Audiologist, PhD">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="s-template">Default template</label>
                            <select id="s-template" wire:model="default_template" class="form-select @error('default_template') is-invalid @enderror">
                                @foreach ($this->templates as $t)
                                    <option value="{{ $t['key'] }}" wire:key="dt-{{ $t['key'] }}">{{ $t['name'] }}{{ $t['builtin'] ? '' : ' (custom)' }}</option>
                                @endforeach
                            </select>
                            @error('default_template') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="s-ink">Printing</label>
                            <select id="s-ink" wire:model="ink" class="form-select @error('ink') is-invalid @enderror" aria-describedby="s-ink-help">
                                @foreach (Ink::cases() as $choice)
                                    <option value="{{ $choice->value }}" wire:key="ink-{{ $choice->value }}">{{ $choice->label() }}</option>
                                @endforeach
                            </select>
                            <div class="form-text" id="s-ink-help">Choose black and white if your clinic has no colour printer. Graphs have a white background in both.</div>
                            @error('ink') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12">
                            <div class="fw-medium mb-1">Letterhead paper</div>
                            <p class="text-muted fs-13 mb-2">Space the clinical report leaves blank for your printed header and footer. Measure it on your paper with a ruler, or drag the two lines in the print preview.</p>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="s-paper-size">Paper size</label>
                                    <select id="s-paper-size" wire:model="paper_size" class="form-select @error('paper_size') is-invalid @enderror">
                                        @foreach (ClinicalReport::SIZES as $value => $label)
                                            <option value="{{ $value }}" wire:key="ps-{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('paper_size') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                @foreach (['letterhead_top' => 'Header space', 'letterhead_bottom' => 'Footer space'] as $field => $label)
                                    <div class="col-md-4" wire:key="lh-{{ $field }}">
                                        <label class="form-label" for="s-{{ $field }}">{{ $label }}</label>
                                        <div class="input-group has-validation">
                                            <input id="s-{{ $field }}" type="number" min="5" max="{{ $field === 'letterhead_top' ? 70 : 90 }}" step="1" wire:model="{{ $field }}" class="form-control @error($field) is-invalid @enderror">
                                            <span class="input-group-text">mm</span>
                                            @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h6 class="fw-semibold mb-1">Audiogram</h6>
                    <p class="text-muted fs-13">Scale used for the degree of hearing loss and to draw the "Severity areas" overlay on reports and in the patient portal. Each person can view another scale on the AUD screen.</p>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="s-scale">Hearing-loss scale</label>
                            <select id="s-scale" wire:model="hearing_scale" class="form-select @error('hearing_scale') is-invalid @enderror">
                                @foreach (HearingScale::cases() as $scale)
                                    <option value="{{ $scale->value }}" wire:key="hs-{{ $scale->value }}">{{ $scale->label() }} — {{ $scale->fullName() }} · PTA {{ $scale->rangeLabel(true) }}</option>
                                @endforeach
                            </select>
                            @error('hearing_scale') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <hr class="my-4">
                    <h6 class="fw-semibold mb-1">Client categories</h6>
                    <p class="text-muted fs-13">Options for Category 1 and Category 2 on the client form, one per line.</p>
                    <textarea wire:model="categories" rows="5" class="form-control @error('categories') is-invalid @enderror" aria-label="Client categories"></textarea>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save"><i class="ri-save-3-line me-1"></i>Save settings</button>
                </div>
            </form>
        </div>

        <div class="col-xl-5">
            @foreach (['logo' => ['Logo', 'Shown in the report letterhead (Logo block).'], 'signature' => ['Signature', 'Placed above the signatory name (Signature / stamp block).'], 'stamp' => ['Stamp', 'Clinic stamp beside the signature.']] as $kind => [$label, $help])
                @php($path = $this->imagePath($kind))
                <div class="card mb-4" wire:key="img-{{ $kind }}">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="oto-brand-preview">
                            @if ($path)
                                <img src="{{ \App\Support\LabFiles::url($path) }}" alt="{{ $label }}">
                            @else
                                <i class="ri-image-line fs-2 text-muted"></i>
                            @endif
                        </div>
                        <div class="flex-grow-1">
                            <h6 class="mb-1 fw-semibold">{{ $label }}</h6>
                            <p class="text-muted fs-13 mb-2">{{ $help }} PNG with a transparent background works best.</p>
                            <div class="d-flex gap-2">
                                <label class="btn btn-sm btn-light mb-0">
                                    <span wire:loading.remove wire:target="{{ $kind }}"><i class="ri-upload-2-line me-1"></i>{{ $path ? 'Replace' : 'Upload' }}</span>
                                    <span wire:loading wire:target="{{ $kind }}">Uploading…</span>
                                    <input type="file" accept="image/*" class="d-none" wire:model="{{ $kind }}">
                                </label>
                                @if ($path)
                                    <button type="button" class="btn btn-sm btn-light text-danger" wire:click="removeImage('{{ $kind }}')">Remove</button>
                                @endif
                            </div>
                            @error($kind) <div class="text-danger fs-12 mt-1" role="alert">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
