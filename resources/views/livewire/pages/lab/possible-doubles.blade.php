<?php

use App\Models\PossibleDouble;
use App\Offline\JoinClients;
use App\Offline\Laptop;
use App\Support\ClinicClock;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/* Clients who may have been registered twice, once on the laptop and once on the website. */
new #[Layout('layouts.app')] #[Title('Possible doubles')] class extends Component {
    #[Computed]
    public function doubles()
    {
        return PossibleDouble::whereNull('dismissed_at')->with([
            'first' => fn ($q) => $q->withCount('audiologySessions'),
            'second' => fn ($q) => $q->withCount('audiologySessions'),
        ])->latest('id')->limit(50)->get();
    }

    public function join(int $id, int $keep, JoinClients $clients): void
    {
        abort_if(Laptop::is(), 403);
        $double = PossibleDouble::with('first', 'second')->findOrFail($id);
        abort_unless(in_array($keep, [$double->patient_a_id, $double->patient_b_id], true), 400);
        [$kept, $extra] = $keep === $double->patient_a_id ? [$double->first, $double->second] : [$double->second, $double->first];
        $this->authorize('update', $kept);
        $this->authorize('delete', $extra);

        $clients->handle(auth()->user()->lab, $kept, $extra);
        unset($this->doubles);
        $this->dispatch('toast', message: "Joined into {$kept->person_id}, {$kept->full_name}.");
    }

    public function different(int $id, JoinClients $clients): void
    {
        abort_if(Laptop::is(), 403);
        $clients->differentPeople(PossibleDouble::with('first', 'second')->findOrFail($id));
        unset($this->doubles);
        $this->dispatch('toast', message: 'Both clients stay as they are.', type: 'secondary');
    }
}; ?>

<div>
    <x-page-header title="Possible doubles" subtitle="Clients who may be registered twice. You decide; nothing is joined by a guess." :breadcrumbs="['Lab settings' => route('lab.offline'), 'Possible doubles']" />

    @if (Laptop::is())
        <div class="alert alert-info">Doubles are joined on the website. This laptop gets the result by itself.</div>
    @endif

    @forelse ($this->doubles as $double)
        <div class="card mb-4" wire:key="double-{{ $double->id }}">
            <div class="card-body">
                <div class="row g-4">
                    @foreach ([$double->first, $double->second] as $client)
                        @php $other = $client->is($double->first) ? $double->second : $double->first; @endphp
                        <div class="col-md-6" wire:key="double-{{ $double->id }}-{{ $client->id }}">
                            <h6 class="fw-semibold mb-2"><a href="{{ route('lab.clients', ['client' => $client->id]) }}" wire:navigate>{{ $client->full_name }}</a></h6>
                            <dl class="row fs-14 mb-3">
                                @foreach (['Person ID' => fn ($c) => $c->person_id, 'Birth date' => fn ($c) => $c->birth_date->format('d M Y'), 'Gender' => fn ($c) => $c->gender->label(), 'CNIC' => fn ($c) => $c->cnic_display, 'Mobile' => fn ($c) => $c->mobile_display, 'Address' => fn ($c) => $c->address] as $label => $get)
                                    <dt class="col-4 text-muted fw-normal">{{ $label }}</dt>
                                    <dd class="col-8 mb-1 {{ $get($client) && $get($client) === $get($other) ? 'text-success fw-medium' : '' }}">{{ $get($client) ?: '—' }}</dd>
                                @endforeach
                                <dt class="col-4 text-muted fw-normal">Sessions</dt><dd class="col-8 mb-1">{{ $client->audiology_sessions_count }}</dd>
                                <dt class="col-4 text-muted fw-normal">Registered</dt><dd class="col-8 mb-0">{{ ClinicClock::show($client->created_at)->format('d M Y H:i') }}</dd>
                            </dl>
                            @unless (Laptop::is())
                                <button type="button" class="btn btn-sm btn-primary"
                                        x-on:click="otoConfirm(@js('Join both into '.$client->person_id.'?'), @js('Sessions, tests, journal and appointments of '.$other->person_id.' move to '.$client->person_id.'. Different details of '.$other->person_id.' are not kept. This cannot be undone.'), 'Join').then(ok => ok && $wire.join({{ $double->id }}, {{ $client->id }}))">
                                    Same person, keep this one
                                </button>
                            @endunless
                        </div>
                    @endforeach
                </div>
            </div>
            @unless (Laptop::is())
                <div class="card-footer"><button type="button" class="btn btn-sm btn-light" wire:click="different({{ $double->id }})">These are different people</button></div>
            @endunless
        </div>
    @empty
        <div class="card"><div class="card-body text-center text-muted py-5">No possible doubles.</div></div>
    @endforelse
</div>
