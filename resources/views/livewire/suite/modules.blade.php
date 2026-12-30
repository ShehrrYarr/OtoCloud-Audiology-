<?php

use App\DeviceTests\DeviceResults;
use App\Diagnostics\Catalog;
use App\Models\AudiologySession;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/*
 * A Diagnostic Suite tab holding one or more extended tests (e.g. SPEECH: Speech table … QuickSIN).
 * On ABR and OAE, tests that came from the Sentiero are shown first; the forms stay for entry by hand.
 */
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

        if (! in_array($this->module, $this->choices, true)) {
            $this->module = $this->choices[0];
        }
    }

    /** @return list<string> */
    #[Computed]
    public function choices(): array
    {
        $forms = Catalog::GROUPS[$this->group]['modules'];
        $kind = DeviceResults::KINDS[$this->group] ?? null;

        return $kind && $this->session->deviceTests()->whereIn('type', $kind)->exists() ? ['sentiero', ...$forms] : $forms;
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
        abort_unless(in_array($module, $this->choices, true), 400);
        $this->module = $module;
    }
}; ?>

<div>
    @if (count($this->choices) > 1)
        <ul class="nav nav-pills oto-module-pills mb-3" role="tablist">
            @foreach ($this->choices as $key)
                <li class="nav-item" role="presentation" wire:key="pill-{{ $key }}">
                    <button type="button" wire:click="choose('{{ $key }}')" role="tab" aria-selected="{{ $module === $key ? 'true' : 'false' }}"
                            @class(['nav-link d-flex align-items-center gap-2', 'active' => $module === $key])>
                        {{ $key === 'sentiero' ? 'Sentiero' : Catalog::get($key)['label'].($this->choices[0] === 'sentiero' ? ' by hand' : '') }}
                        @if ($key === 'sentiero' || in_array($key, $this->filled, true))
                            <span class="oto-filled-dot" title="Has results"></span>
                        @endif
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($module !== 'sentiero')
        <livewire:suite.module :session="$this->session" :module="$module" :key="'mod-'.$sessionId.'-'.$module" />
    @elseif ($group === 'abr')
        <livewire:suite.abr :session="$this->session" :key="'abr-'.$sessionId" />
    @else
        <livewire:suite.oae :session="$this->session" :key="'oae-'.$sessionId" />
    @endif
</div>
