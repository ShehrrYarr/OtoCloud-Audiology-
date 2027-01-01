<?php

use App\Models\HelperConnection;
use App\Models\OfflineClinic;
use App\Models\PossibleDouble;
use App\Models\SyncHistory;
use App\Offline\HistoryList;
use App\Offline\Laptop;
use App\Offline\Package;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/*
 * Lab settings › Offline. On the website: the PIN, the setup code, the installer, its guide and
 * what the sync found. On the laptop: what is still waiting to be sent.
 */
new #[Layout('layouts.app')] #[Title('Offline')] class extends Component {
    public string $pin = '';

    public string $pinAgain = '';

    /** Shown once right after it is made. */
    public ?string $code = null;

    #[Computed]
    public function clinic(): OfflineClinic
    {
        return OfflineClinic::of(auth()->user()->lab_id);
    }

    /** Anyone can sign in to the demo lab, so it gets no laptop. */
    public function demo(): bool
    {
        return auth()->user()->lab->is_demo;
    }

    #[Computed]
    public function package(): ?Package
    {
        return Package::current();
    }

    #[Computed]
    public function doubles(): int
    {
        return PossibleDouble::whereNull('dismissed_at')->count();
    }

    #[Computed]
    public function history()
    {
        return SyncHistory::latest('id')->limit(30)->get();
    }

    #[Computed]
    public function problems()
    {
        return DB::table('sync_records')->where('pending', true)->whereNotNull('problem')->limit(20)->get();
    }

    private function guard(): void
    {
        abort_if(Laptop::is() || $this->demo(), 403);
    }

    public function savePin(AuditLogger $audit): void
    {
        $this->guard();
        $this->validate(
            ['pin' => OfflineClinic::pinRules(), 'pinAgain' => ['same:pin']],
            ['pin.regex' => 'The PIN has 6 digits.', 'pinAgain.same' => 'The two PINs are not the same.'],
            ['pin' => 'PIN'],
        );
        $this->clinic->setPin($this->pin);
        $audit->log('offline.pin_set', auth()->user()->lab, 'Offline PIN changed');
        $this->reset('pin', 'pinAgain');
        unset($this->clinic);
        $this->dispatch('toast', message: 'PIN saved. The laptop learns it at its next sync.');
    }

    public function makeCode(AuditLogger $audit): void
    {
        $this->guard();
        abort_unless($this->clinic->pin_hash && HelperConnection::isSafe(request()), 403);
        $this->code = $this->clinic->newSetupCode();
        $audit->log('offline.code_made', auth()->user()->lab, 'Setup code made for an offline laptop');
        unset($this->clinic);
    }

    public function done(): void
    {
        $this->code = null;
    }

    public function restore(int $id, HistoryList $list, AuditLogger $audit): void
    {
        $this->guard();
        $entry = SyncHistory::findOrFail($id);
        if ($list->restore($entry)) {
            $audit->log('offline.value_restored', $list->row($entry), $list->name($entry).': older value put back ('.$list->field($entry).')');
            $this->dispatch('toast', message: 'The older value is back.');
        } else {
            $this->dispatch('toast', message: 'This entry was deleted meanwhile.', type: 'warning');
        }
        unset($this->history);
    }

    public function syncNow(): void
    {
        abort_unless(Laptop::is(), 404);
        // Entries the website did not take get another chance.
        DB::table('sync_records')->where('pending', true)->update(['problem' => null]);
        Laptop::requestSync();
        unset($this->problems);
        $this->dispatch('toast', message: 'Sync started.');
    }
}; ?>

@php
    $laptop = Laptop::is();
    $link = config('otocloud.offline.link');
    $list = app(HistoryList::class);
@endphp

<div>
    <x-page-header title="Lab settings" subtitle="Keep working on the clinic's laptop when the internet is down." />
    <x-settings-tabs active="lab.offline" />

    @if ($this->demo())
        <div class="alert alert-info">
            <i class="ri-information-line me-1" aria-hidden="true"></i>
            Working offline cannot be set up in the demo lab, because every visitor can see what is in it. Every real clinic finds the installer and the setup guide here.
        </div>
    @elseif ($laptop)
        @php $error = Laptop::get('error'); $waiting = Laptop::waiting(); @endphp
        <div class="card mb-0" wire:poll.10s>
            <div class="card-body">
                <h5 class="card-title mb-3">This laptop</h5>
                <dl class="row mb-3">
                    <dt class="col-sm-4 col-xl-3 text-muted fw-normal">Entries not sent yet</dt><dd class="col-sm-8 col-xl-9">{{ $waiting ?: 'None. Everything is on the website.' }}</dd>
                    <dt class="col-sm-4 col-xl-3 text-muted fw-normal">Last contact with the website</dt><dd class="col-sm-8 col-xl-9">{{ Laptop::lastContact()?->diffForHumans() ?? 'Never' }}</dd>
                    <dt class="col-sm-4 col-xl-3 text-muted fw-normal">Now</dt><dd class="col-sm-8 col-xl-9">{{ $error ? $error['message'] : 'Connected' }}</dd>
                    <dt class="col-sm-4 col-xl-3 text-muted fw-normal">Version</dt><dd class="col-sm-8 col-xl-9">{{ config('otocloud.offline.version') ?? '—' }}</dd>
                </dl>
                <button type="button" class="btn btn-primary" wire:click="syncNow"><i class="ri-refresh-line me-1" aria-hidden="true"></i>Sync now</button>
                <p class="text-muted fs-13 mt-3 mb-0">The PIN is changed on the website, under Lab settings, Offline.</p>
            </div>
            @if ($this->problems->isNotEmpty())
                <div class="card-body border-top">
                    <div class="alert alert-warning mb-0">
                        <div class="fw-semibold mb-1">{{ $this->problems->count() }} {{ Str::plural('entry', $this->problems->count()) }} could not be sent. They are still on this laptop.</div>
                        <ul class="mb-0">
                            @foreach ($this->problems as $problem)
                                <li wire:key="problem-{{ $problem->id }}">{{ $list->name(new SyncHistory(['type' => $problem->type])) }}: {{ $problem->problem }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>
    @else
        <div class="row g-4">
            <div class="col-xl-7">
                <div class="card mb-0">
                    <div class="card-header"><h5 class="card-title mb-0">Set up the clinic's laptop</h5></div>
                    <div class="card-body oto-steps">
                        <section>
                            <h6 class="fw-semibold">1. Choose the offline PIN</h6>
                            <p class="text-muted fs-14">Staff type these 6 digits to open OtoCloud on the laptop. {{ $this->clinic->pin_hash ? 'A PIN is set ('.ClinicClock::show($this->clinic->pin_set_at)->format('d M Y').'). You can change it at any time.' : 'No PIN is set yet.' }}</p>
                            <form wire:submit="savePin" class="row g-2 align-items-start" novalidate>
                                <div class="col-sm-4">
                                    <label class="form-label" for="o-pin">{{ $this->clinic->pin_hash ? 'New PIN' : 'PIN' }}</label>
                                    <input id="o-pin" type="password" inputmode="numeric" maxlength="6" autocomplete="new-password" wire:model="pin" class="form-control @error('pin') is-invalid @enderror">
                                    @error('pin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="o-pin2">Repeat it</label>
                                    <input id="o-pin2" type="password" inputmode="numeric" maxlength="6" autocomplete="new-password" wire:model="pinAgain" class="form-control @error('pinAgain') is-invalid @enderror">
                                    @error('pinAgain') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-4"><span class="form-label d-none d-sm-block" aria-hidden="true">&nbsp;</span><button type="submit" class="btn btn-primary">Save PIN</button></div>
                            </form>
                        </section>
                        <section>
                            <h6 class="fw-semibold">2. Install OtoCloud on the laptop</h6>
                            <p class="text-muted fs-14">Open this page on the clinic's laptop (Windows 10 or 11), download the installer and open it. Windows may say that the publisher is unknown: choose "More info", then "Run anyway".</p>
                            @if ($this->package)
                                <a href="{{ route('lab.offline.installer') }}" class="btn btn-primary" download><i class="ri-download-2-line me-1" aria-hidden="true"></i>Download installer</a>
                                <span class="text-muted fs-13 ms-2">Version {{ $this->package->version }}, {{ Number::fileSize(filesize($this->package->installerPath())) }}. It can also be copied to a USB stick.</span>
                            @else
                                <div class="alert alert-secondary mb-0">The installer is not available yet. Please contact the OtoCloud team.</div>
                            @endif
                        </section>
                        <section>
                            <h6 class="fw-semibold">3. Connect the laptop with a setup code</h6>
                            <p class="text-muted fs-14">After installing, OtoCloud opens in the browser and asks for this code. It works once, for {{ OfflineClinic::SETUP_CODE_HOURS }} hours.</p>
                            @if ($code)
                                <div class="alert alert-success mb-0" role="status">
                                    <div class="fw-semibold mb-2">Copy this code now. It is shown only once.</div>
                                    <div class="input-group" x-data="{ copied: false }">
                                        <input type="text" readonly class="form-control font-monospace" aria-label="Setup code" value="{{ $code }}" x-ref="code" x-on:focus="$el.select()">
                                        <button type="button" class="btn btn-success"
                                                x-on:click="$refs.code.select(); (navigator.clipboard ? navigator.clipboard.writeText($refs.code.value) : Promise.resolve(document.execCommand('copy'))).then(() => copied = true)">
                                            <i class="ri-file-copy-line me-1" aria-hidden="true"></i><span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                                        </button>
                                        <button type="button" class="btn btn-light" wire:click="done">Done</button>
                                    </div>
                                </div>
                            @elseif ($this->clinic->hasLaptop())
                                <button type="button" class="btn btn-outline-primary"
                                        x-on:click="otoConfirm('Set up another laptop?', 'Each clinic has one offline laptop. When the new one is connected, the old one stops syncing. First make sure that the old one shows no entries waiting to be sent.', 'Make setup code').then(ok => ok && $wire.makeCode())">
                                    <i class="ri-key-2-line me-1" aria-hidden="true"></i>Replace the laptop
                                </button>
                            @else
                                <button type="button" class="btn btn-primary" wire:click="makeCode" @disabled(! $this->clinic->pin_hash)><i class="ri-key-2-line me-1" aria-hidden="true"></i>Make setup code</button>
                                @if (! $this->clinic->pin_hash) <span class="text-muted fs-13 ms-2">Choose the PIN first.</span> @endif
                            @endif
                            <p class="text-muted fs-13 mt-3 mb-0">Does OtoCloud on the laptop show another clinic? On its PIN page, choose "Use this laptop for another clinic" first.</p>
                        </section>
                        <section>
                            <h6 class="fw-semibold">4. Wait for the first download</h6>
                            <p class="text-muted fs-14 mb-0">The laptop copies all clients, tests, reports and pictures of your clinic. After that it is ready.</p>
                        </section>
                        <section x-data="laptopSwitch">
                            <h6 class="fw-semibold">5. Switch by itself when the internet stops</h6>
                            <p class="text-muted fs-14">Turn this on in the browser of the clinic's laptop only. On other computers there is no OtoCloud to switch to.</p>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="o-switch" :checked="on" x-on:change="toggle()">
                                <label class="form-check-label" for="o-switch">This computer is the clinic's laptop</label>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
            <div class="col-xl-5">
                <div class="card mb-4">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Your laptop</h5>
                        @if ($this->clinic->hasLaptop())
                            @php $late = ! $this->clinic->last_sync_at || $this->clinic->last_sync_at->lt(now()->subDays(Laptop::REMIND_AFTER_DAYS)); @endphp
                            <dl class="row mb-0">
                                <dt class="col-5 text-muted fw-normal">Computer</dt><dd class="col-7 text-break">{{ $this->clinic->laptop_name }}</dd>
                                <dt class="col-5 text-muted fw-normal">Last sync</dt><dd class="col-7">{{ $this->clinic->last_sync_at?->diffForHumans() ?? 'First download is running' }}</dd>
                                <dt class="col-5 text-muted fw-normal">Version</dt><dd class="col-7 mb-0">{{ $this->clinic->laptop_version ?? '—' }}</dd>
                            </dl>
                            @if ($late && $this->clinic->last_sync_at)
                                <div class="alert alert-warning mt-3 mb-0">This laptop has not synced for a while. Connect it to the internet, so that its entries reach the website.</div>
                            @endif
                        @else
                            <p class="text-muted mb-0">No laptop is set up yet.</p>
                        @endif
                    </div>
                </div>
                <div class="card mb-0">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Every day</h5>
                        <ul class="ps-3 mb-0 oto-guide">
                            <li><strong>With internet:</strong> work here on the website as usual. The laptop copies every change by itself.</li>
                            <li><strong>The internet stops:</strong> the website moves to the laptop's own OtoCloud after 5 seconds, and you enter the PIN. If something isn't saved yet, the page stays open and shows a button instead.</li>
                            <li><strong>You can also open it yourself:</strong> <span class="font-monospace text-break">{{ $link }}</span> in the laptop's browser, or the OtoCloud icon on the desktop. This also works after the laptop was switched off.</li>
                            <li><strong>Internet is back:</strong> your entries are sent by themselves. A message then offers to continue on the website.</li>
                            <li><strong>OtoCloud Helper:</strong> it sends ABR and OAE tests to the website, and to the laptop when there is no internet.</li>
                            <li><strong>Client numbers:</strong> clients registered on the laptop get numbers from 501, so no number is given twice.</li>
                            <li><strong>Connect at least once a week.</strong> Entries that are not sent yet exist only on the laptop and are lost if it breaks. After {{ Laptop::DAYS }} days without internet OtoCloud closes on the laptop. Connect it once and it opens again.</li>
                            <li><strong>Protect the laptop:</strong> it holds patient data. Use a Windows password and turn on disk encryption (Windows Settings, search for "encryption").</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        @if ($this->clinic->set_up_at)
            <div class="card mt-4 mb-0">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <div class="flex-grow-1">
                        <h5 class="card-title mb-0">Changed in both places</h5>
                        <p class="text-muted fs-13 mb-0">If the same thing was changed on the laptop and here, the newest change counts. The older ones are kept in this list.</p>
                    </div>
                    <a href="{{ route('lab.doubles') }}" wire:navigate class="btn btn-light">Possible doubles @if ($this->doubles)<span class="badge bg-warning text-dark ms-1">{{ $this->doubles }}</span>@endif</a>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="bg-body-tertiary"><tr><th scope="col">Entry</th><th scope="col">Older value</th><th scope="col">Kept value</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                            @forelse ($this->history as $entry)
                                @php $row = $list->row($entry); @endphp
                                <tr wire:key="history-{{ $entry->id }}">
                                    <td><div class="fw-medium">{{ $list->name($entry) }}: {{ $list->field($entry) }}</div><div class="fs-12 text-muted">{{ $list->owner($entry, $row) }}</div></td>
                                    <td class="oto-cell-wrap">{{ $list->value($entry, $entry->old_value) }}<div class="fs-12 text-muted">{{ $entry->old_from === 'laptop' ? 'Laptop' : 'Website' }}, {{ ClinicClock::show($entry->old_changed_at)->format('d M H:i') }}</div></td>
                                    <td class="oto-cell-wrap">{{ $list->value($entry, $entry->kept_value) }}</td>
                                    <td class="text-end">
                                        @if ($entry->restored_at) <span class="text-muted fs-13">Put back</span>
                                        @elseif ($row) <button type="button" class="btn btn-sm btn-light" wire:click="restore({{ $entry->id }})">Use older value</button> @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-4">Nothing was changed in both places.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</div>
