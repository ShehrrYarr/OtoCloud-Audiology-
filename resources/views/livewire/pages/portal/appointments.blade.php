<?php

use App\Portal\PortalAccess;
use App\Support\ClinicClock;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('My appointments')] class extends Component {
    #[Computed]
    public function appointments()
    {
        return PortalAccess::patient()->appointments()->orderByDesc('scheduled_at')->get()
            ->partition(fn ($a) => $a->scheduled_at->gte(ClinicClock::now()->startOfDay()));
    }
}; ?>

@php
    [$upcoming, $past] = $this->appointments;
    $lab = auth()->user()->lab;
    $phone = \App\Support\Identifiers::formatPhone($lab->phone);
@endphp

<div>
    <x-page-header title="My appointments" :subtitle="'To book, change or cancel an appointment, contact '.$lab->name.($phone ? ' on '.$phone : '').'.'" />

    @foreach (['Upcoming' => $upcoming->sortBy('scheduled_at'), 'Past' => $past] as $heading => $list)
        <div class="card {{ $loop->last ? 'mb-0' : 'mb-4' }}" wire:key="apt-section-{{ $loop->index }}">
            <div class="card-header"><h5 class="card-title mb-0">{{ $heading }}</h5></div>
            <ul class="list-group list-group-flush">
                @forelse ($list as $a)
                    <li class="list-group-item d-flex flex-wrap gap-2 align-items-center" wire:key="apt-{{ $a->id }}">
                        <div class="text-center rounded-3 bg-body-tertiary px-3 py-2 me-2" style="min-width: 4.5rem">
                            <div class="fs-12 text-muted text-uppercase">{{ $a->scheduled_at->format('M') }}</div>
                            <div class="fs-4 fw-semibold lh-1">{{ $a->scheduled_at->format('d') }}</div>
                        </div>
                        <div class="flex-grow-1">
                            <div class="fw-medium">{{ $a->service_type->label() }}</div>
                            <div class="fs-13 text-muted">{{ $a->scheduled_at->format('l, g:i A') }}{{ $a->reference ? ' · Ref '.$a->reference : '' }}</div>
                        </div>
                        <span class="badge bg-{{ $a->status->badge() }}-subtle text-{{ $a->status->badge() }}">{{ $a->status->label() }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-center text-muted py-5">No {{ strtolower($heading) }} appointments.</li>
                @endforelse
            </ul>
        </div>
    @endforeach
</div>
