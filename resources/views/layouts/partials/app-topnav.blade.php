{{--
    Lab admin top bar menu (Herozi "horizontal" layout, one row). Shown only when
    <html data-main-layout="horizontal">; active states are worked out server-side
    because the header is re-rendered on every wire:navigate.
--}}
@php($nav = \App\Support\Navigation::topBar(auth()->user()))

<a href="{{ route('lab.dashboard') }}" wire:navigate class="oto-brand oto-topbar-brand flex-shrink-0">
    <span class="oto-brand-mark"><x-brand-mark /></span>
    <span class="fs-5 d-none d-sm-inline">OtoCloud</span>
</a>

{{-- Wide screens: one row of links. --}}
<nav class="oto-topnav" aria-label="Main navigation">
    @foreach ($nav['links'] as $item)
        <a href="{{ route($item['route']) }}" wire:navigate wire:key="tn-{{ $item['route'] }}"
           @if ($item['short'] !== $item['label']) title="{{ $item['label'] }}" @endif
           @class(['oto-topnav-link', 'active' => $item['active']]) @if ($item['active']) aria-current="page" @endif>
            <i class="{{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['short'] }}</span>
        </a>
    @endforeach
    @foreach ($nav['groups'] as $group)
        <div class="dropdown" wire:key="tn-group-{{ $loop->index }}">
            <button type="button" @class(['oto-topnav-link dropdown-toggle', 'active' => $group['active']]) data-bs-toggle="dropdown" aria-expanded="false">
                <i class="{{ $group['icon'] }}" aria-hidden="true"></i><span>{{ $group['label'] }}</span>
            </button>
            <ul class="dropdown-menu">
                @foreach ($group['items'] as $item)
                    <li wire:key="tn-{{ $item['route'] }}">
                        <a href="{{ route($item['route']) }}" wire:navigate @class(['dropdown-item', 'active' => $item['active']]) @if ($item['active']) aria-current="page" @endif>
                            <i class="{{ $item['icon'] }} me-2" aria-hidden="true"></i>{{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

{{-- Narrower screens: everything in one dropdown panel. --}}
<div class="dropdown oto-topnav-burger">
    <button type="button" class="btn btn-light-light icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu">
        <i class="ri-menu-line fs-5"></i>
    </button>
    <div class="dropdown-menu oto-topnav-panel">
        @foreach (\App\Support\Navigation::for(auth()->user()) as $section)
            <h6 class="dropdown-header" wire:key="tp-title-{{ $loop->index }}">{{ $section['title'] }}</h6>
            @foreach ($section['items'] as $item)
                @php($active = \App\Support\Navigation::isActive($item['route'], request()))
                <a href="{{ route($item['route']) }}" wire:navigate wire:key="tp-{{ $item['route'] }}"
                   @class(['dropdown-item', 'active' => $active]) @if ($active) aria-current="page" @endif>
                    <i class="{{ $item['icon'] }} me-2" aria-hidden="true"></i>{{ $item['label'] }}
                </a>
            @endforeach
        @endforeach
    </div>
</div>
