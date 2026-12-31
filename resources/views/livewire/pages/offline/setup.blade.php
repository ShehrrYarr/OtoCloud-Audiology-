<?php

use App\Offline\Laptop;
use App\Offline\SyncProblem;
use App\Offline\SyncRunner;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/* On a clinic's laptop, once: enter the setup code, then wait for the first download. */
new
#[Layout('layouts.auth', ['heading' => 'Set up this laptop', 'subheading' => 'You need the internet for this step only.', 'bannerTitle' => 'OtoCloud without internet', 'bannerText' => 'Register clients, test and print, even when the internet is down.'])]
#[Title('Set up this laptop')]
class extends Component {
    public string $code = '';

    public function connected(): bool
    {
        return Laptop::get('token') !== null;
    }

    public function connect(SyncRunner $sync): void
    {
        abort_unless(Laptop::is() && ! Laptop::isReady(), 404);
        $this->validate(['code' => ['required', 'string', 'max:300']], [], ['code' => 'setup code']);
        set_time_limit(700);

        try {
            $sync->setUp($this->code, gethostname() ?: 'Laptop');
        } catch (SyncProblem $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        $this->code = '';
        Laptop::requestSync();
    }

    public function check(): void
    {
        if (Laptop::isReady()) {
            $this->redirectRoute('laptop.pin');
        }
    }
}; ?>

<div>
    @if (! $this->connected())
        @if (Laptop::get('clinic_removed'))
            <div class="alert alert-success" role="status">The clinic was removed from this laptop. You can set it up for another clinic now.</div>
        @endif
        <form wire:submit="connect" class="form-custom" novalidate>
            <div class="mb-4">
                <label class="form-label" for="setup-code">Setup code</label>
                <textarea id="setup-code" wire:model="code" rows="3" class="form-control font-monospace @error('code') is-invalid @enderror" autocomplete="off" spellcheck="false" autofocus></textarea>
                @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="form-text">On the OtoCloud website, open Lab settings, then Offline, and press "Make setup code". Copy the whole code and paste it here.</div>
            </div>
            <button type="submit" class="btn btn-primary rounded-2 w-100" wire:loading.attr="disabled" wire:target="connect">
                <span wire:loading.remove wire:target="connect">Connect this laptop</span>
                <span wire:loading wire:target="connect">Connecting…</span>
            </button>
        </form>
    @else
        @php
            $left = Laptop::get('left');
            $error = Laptop::get('error');
        @endphp
        <div class="text-center" wire:poll.2s="check" role="status">
            <div class="spinner-border text-primary mb-4" aria-hidden="true"></div>
            <h5>Downloading your clinic's data</h5>
            <p class="text-muted mb-0">
                @if ($left) {{ number_format($left) }} entries to go. @else This can take a few minutes. @endif
                Keep the laptop on and connected.
            </p>
            @if ($error)
                <div class="alert alert-warning mt-4 mb-0">{{ $error['message'] }} The download goes on by itself.</div>
            @endif
        </div>
    @endif
</div>
