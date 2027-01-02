@props(['active'])
{{-- Lab settings sections. --}}
<nav class="nav nav-tabs mb-4" aria-label="Lab settings sections">
    @foreach (['lab.settings' => ['Clinic & reports', 'ri-hospital-line'], 'lab.header-footer' => ['Header & footer', 'ri-layout-top-2-line'], 'lab.doctors' => ['Referring doctors', 'ri-stethoscope-line'], 'lab.history-checks' => ['History checks', 'ri-checkbox-multiple-line'], 'lab.helper' => ['Sentiero', 'ri-usb-line'], 'lab.offline' => ['Offline', 'ri-wifi-off-line']] as $route => [$label, $icon])
        <a href="{{ route($route) }}" wire:navigate wire:key="settings-tab-{{ $route }}"
           @class(['nav-link', 'active' => $active === $route]) @if ($active === $route) aria-current="page" @endif>
            <i class="{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
        </a>
    @endforeach
</nav>
