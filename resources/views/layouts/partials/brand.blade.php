<a href="{{ route(auth()->user()->homeRoute()) }}" wire:navigate class="oto-brand">
    {{-- Herozi toggles these two by sidebar mode; no display utilities on them (they'd win with !important). --}}
    <span class="app-sidebar-logo-minimize"><span class="oto-brand-mark"><x-brand-mark /></span></span>
    <span class="app-sidebar-logo-default"><span class="oto-brand-inner"><span class="oto-brand-mark"><x-brand-mark /></span><span class="fs-5">OtoCloud</span></span></span>
</a>
