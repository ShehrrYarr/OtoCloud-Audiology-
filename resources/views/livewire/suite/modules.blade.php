<?php

use App\Diagnostics\Catalog;
use App\Models\AudiologySession;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/* A Diagnostic Suite tab holding one or more extended tests (e.g. SPEECH: Speech table … QuickSIN). */
new class extends Component {
    #[Locked]
    public int $sessionId;

    #[Locked]
    public string $group;

    #[Url(as: 'module', history: true)]
    public string $module = '';

    public function mount(AudiologySession $session, string $group): void
    {
        $this->authorize('update', $session->patient);
        abort_unless(isset(Catalog::GROUPS[$group]), 404);

        $this->sessionId = $session->id;
        $this->group = $group;

        if (! in_array($this->module, Catalog::GROUPS[$group]['modules'], true)) {
            $this->module = Catalog::GROUPS[$group]['modules'][0];
        }
    }

    #[Computed]
    public function session(): AudiologySession
    {
        return AudiologySession::findOrFail($this->sessionId);
    }

    /** Module keys of this session that hold data. */
    #[Computed]
    public function filled(): array
    {
        return $this->session->modules()->pluck('module_key')->all();
    }

    #[On('module-saved')]
    public function refreshFilled(): void
    {
        unset($this->filled);
    }

    public function choose(string $module): void
    {
        abort_unless(in_array($module, Catalog::GROUPS[$this->group]['modules'], true), 400);
        $this->module = $module;
    }
}; ?>

<div>
    @if (count(Catalog::GROUPS[$group]['modules']) > 1)
        <ul class="nav nav-pills oto-module-pills mb-3" role="tablist">
            @foreach (Catalog::GROUPS[$group]['modules'] as $key)
                <li class="nav-item" role="presentation" wire:key="pill-{{ $key }}">
                    <button type="button" wire:click="choose('{{ $key }}')" role="tab" aria-selected="{{ $module === $key ? 'true' : 'false' }}"
                            @class(['nav-link d-flex align-items-center gap-2', 'active' => $module === $key])>
                        {{ Catalog::get($key)['label'] }}
                        @if (in_array($key, $this->filled, true))
                            <span class="oto-filled-dot" title="Has results"></span>
                        @endif
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    <livewire:suite.module :session="$this->session" :module="$module" :key="'mod-'.$sessionId.'-'.$module" />
</div>
