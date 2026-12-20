<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/*
 * Phase 1 placeholder. The full product page (screenshots, feature tour)
 * is built in Phase 4. Super Admin access is deliberately absent here.
 */
new #[Layout('layouts.public')] #[Title('Cloud audiology workspace')] class extends Component {
}; ?>

<div class="min-vh-100 d-flex flex-column">
    <nav class="border-bottom bg-body">
        <div class="container d-flex align-items-center justify-content-between py-3">
            <a href="{{ route('home') }}" wire:navigate class="oto-brand">
                <span class="oto-brand-mark"><x-brand-mark /></span>
                <span class="fs-5">OtoCloud</span>
            </a>
            <div class="d-flex gap-2">
                <a href="{{ route('portal.login') }}" wire:navigate class="btn btn-light">Customer portal</a>
                <a href="{{ route('login') }}" wire:navigate class="btn btn-primary">Lab Admin sign in</a>
            </div>
        </div>
    </nav>

    <main class="container flex-grow-1 py-10">
        <div class="row justify-content-center text-center mb-10">
            <div class="col-lg-8">
                <h1 class="display-5 fw-bold mb-4">Your audiology clinic, in the cloud</h1>
                <p class="fs-5 text-muted mb-0">
                    Clients, pure-tone audiograms, tympanometry and printable clinical reports —
                    entered manually, with no hardware lock-in.
                </p>
            </div>
        </div>

        <div class="row g-4 justify-content-center">
            <div class="col-md-6 col-xl-5">
                <div class="card h-100 mb-0">
                    <div class="card-body p-6">
                        <span class="avatar avatar-lg avatar-title rounded-3 bg-primary-subtle text-primary fs-3 mb-4"><i class="ri-stethoscope-line"></i></span>
                        <h4 class="mb-2">Lab Admin</h4>
                        <p class="text-muted">Run your lab: clients, journal, AUD and IMP entry, reports and patient portal logins.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('demo.login', 'lab-admin') }}">
                                @csrf
                                <button class="btn btn-primary"><i class="ri-play-circle-line me-1"></i>Try Lab Admin demo</button>
                            </form>
                            <a href="{{ route('login') }}" wire:navigate class="btn btn-light">Sign in</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-5">
                <div class="card h-100 mb-0">
                    <div class="card-body p-6">
                        <span class="avatar avatar-lg avatar-title rounded-3 bg-success-subtle text-success fs-3 mb-4"><i class="ri-user-heart-line"></i></span>
                        <h4 class="mb-2">Customer portal</h4>
                        <p class="text-muted">Patients sign in with email, mobile or CNIC to see results, appointments and reports.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('demo.login', 'customer') }}">
                                @csrf
                                <button class="btn btn-success"><i class="ri-play-circle-line me-1"></i>Try Customer demo</button>
                            </form>
                            <a href="{{ route('portal.login') }}" wire:navigate class="btn btn-light">Sign in</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="border-top py-4 text-center text-muted fs-13">© {{ now()->year }} OtoCloud</footer>
</div>
