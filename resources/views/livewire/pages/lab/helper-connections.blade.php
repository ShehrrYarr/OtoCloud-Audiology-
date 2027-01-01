<?php

use App\DeviceTests\HelperProgram;
use App\Models\HelperConnection;
use App\Offline\Laptop;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/* Lab settings › Sentiero: the computers whose OtoCloud Helper may send device tests to this lab. */
new #[Layout('layouts.app')] #[Title('Sentiero')] class extends Component {
    public string $name = '';

    /** The new code, shown once right after it is made. */
    public ?string $code = null;

    #[Computed]
    public function connections()
    {
        return HelperConnection::orderBy('name')->get();
    }

    #[Computed]
    public function program(): ?HelperProgram
    {
        return HelperProgram::current();
    }

    public function safe(): bool
    {
        return ! Laptop::is() && HelperConnection::isSafe(request());
    }

    /** Anyone can sign in to the demo lab, so real tests must never end up there. */
    public function demo(): bool
    {
        return auth()->user()->lab->is_demo;
    }

    public function create(AuditLogger $audit): void
    {
        abort_if($this->demo() || ! $this->safe(), 403);
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:60']], [], ['name' => 'computer name']);

        $this->code = HelperConnection::issue($this->name);
        $audit->log('helper.connected', null, 'Connection code made for '.$this->name);
        $this->name = '';
        unset($this->connections);
    }

    public function done(): void
    {
        $this->code = null;
    }

    public function disconnect(int $id, AuditLogger $audit): void
    {
        abort_if(Laptop::is(), 403);
        $connection = HelperConnection::findOrFail($id);
        $audit->log('helper.disconnected', null, 'Computer disconnected: '.$connection->name);
        $connection->delete();

        $this->code = null;
        unset($this->connections);
        $this->dispatch('toast', message: "{$connection->name} can no longer send tests.", type: 'secondary');
    }
}; ?>

<div>
    <x-page-header title="Lab settings" subtitle="Computers that send ABR and TEOAE tests from the Sentiero to OtoCloud.">
        <a href="{{ route('lab.device-tests') }}" wire:navigate class="btn btn-light"><i class="ri-inbox-line me-1" aria-hidden="true"></i>Open device tests</a>
    </x-page-header>
    <x-settings-tabs active="lab.helper" />

    @if ($code)
        <div class="alert alert-success" role="status">
            <div class="fw-semibold mb-1">Copy this connection code now. It is shown only once.</div>
            <p class="mb-2">In the OtoCloud Helper on that computer, open <strong>Settings</strong>, paste the code and press <strong>Connect</strong>. Keep the code secret, like a password.</p>
            <div class="input-group" x-data="{ copied: false }">
                <input type="text" readonly class="form-control font-monospace" aria-label="Connection code" value="{{ $code }}" x-ref="code" x-on:focus="$el.select()">
                <button type="button" class="btn btn-success"
                        x-on:click="$refs.code.select(); (navigator.clipboard ? navigator.clipboard.writeText($refs.code.value) : Promise.resolve(document.execCommand('copy'))).then(() => copied = true)">
                    <i class="ri-file-copy-line me-1" aria-hidden="true"></i><span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                </button>
                <button type="button" class="btn btn-light" wire:click="done">Done</button>
            </div>
        </div>
    @endif

    @unless ($this->demo() || Laptop::is())
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">1. Put the OtoCloud Helper on the computer</h5>
                <p class="text-muted fs-14">Open this page on the Windows computer that the Sentiero is connected to, download the Helper and open it. Windows may say that the publisher is unknown: choose "More info", then "Run anyway". You only do this once. After that, the Helper gets new versions by itself.</p>
                @if ($this->program)
                    <a href="{{ route('lab.helper.program') }}" class="btn btn-primary" download><i class="ri-download-2-line me-1" aria-hidden="true"></i>Download Helper</a>
                    <span class="text-muted fs-13 ms-2">Version {{ $this->program->version }}, {{ Number::fileSize($this->program->size) }}</span>
                @else
                    <div class="alert alert-secondary mb-0">The Helper is not available here yet. Please contact the OtoCloud team.</div>
                @endif
            </div>
        </div>
    @endunless

    <div class="card mb-0">
        <div class="card-header">
            @unless ($this->demo() || Laptop::is())
                <h5 class="card-title mb-3">2. Connect it with a code</h5>
            @endunless
            @if ($this->demo())
                <div class="alert alert-info mb-0">
                    <i class="ri-information-line me-1" aria-hidden="true"></i>
                    A Sentiero cannot be connected to the demo lab, because every visitor can see what is in it.
                </div>
            @elseif (Laptop::is())
                <div class="alert alert-info mb-0">
                    <i class="ri-information-line me-1" aria-hidden="true"></i>
                    Computers are connected on the website. A code made there also works on this laptop.
                </div>
            @elseif ($this->safe())
                <form wire:submit="create" class="row g-2 align-items-end" novalidate>
                    <div class="col-sm-6 col-lg-4">
                        <label class="form-label" for="helper-name">Add a computer</label>
                        <input id="helper-name" type="text" wire:model="name" maxlength="60" placeholder="e.g. Clinic laptop" autocomplete="off"
                               class="form-control @error('name') is-invalid @enderror">
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary"><i class="ri-key-2-line me-1" aria-hidden="true"></i>Make connection code</button>
                    </div>
                </form>
            @else
                <div class="alert alert-warning mb-0" role="alert">
                    <i class="ri-lock-unlock-line me-1" aria-hidden="true"></i>
                    This site has no secure (https) connection yet, so names and results would travel unprotected. Connection codes can be made as soon as https is set up.
                </div>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-body-tertiary">
                    <tr><th scope="col">Computer</th><th scope="col">Added</th><th scope="col">Last used</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
                </thead>
                <tbody>
                    @forelse ($this->connections as $connection)
                        <tr wire:key="connection-{{ $connection->id }}">
                            <td class="fw-medium">{{ $connection->name }}</td>
                            <td>{{ ClinicClock::show($connection->created_at)->format('d M Y') }}</td>
                            <td>{{ $connection->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                            <td class="text-end">
                                <button type="button" @class(['btn btn-sm btn-light text-danger', 'd-none' => Laptop::is()]) aria-label="Disconnect {{ $connection->name }}"
                                        x-on:click="otoConfirm(@js('Disconnect '.$connection->name.'?'), 'It can no longer send tests. Tests that already arrived stay. To use it again, make a new code.', 'Disconnect').then(ok => ok && $wire.disconnect({{ $connection->id }}))">
                                    Disconnect
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">No computer is connected yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
