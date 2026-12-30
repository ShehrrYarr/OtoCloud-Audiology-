@php($topBar = \App\Support\LabLayout::usesTopBar(auth()->user()))
<!DOCTYPE html>
<html lang="en" class="h-100" data-main-layout="{{ $topBar ? 'horizontal' : 'vertical' }}" data-nav-position="{{ $topBar ? 'static' : 'sticky' }}" @include('layouts.partials.html-attributes')>
<head>
    @include('layouts.partials.head')
</head>
<body data-shell="app" data-layout="{{ \App\Support\LabLayout::for(auth()->user()) }}" data-role="{{ auth()->user()->role->value }}">
    <a href="#main-content" class="visually-hidden-focusable oto-skip-link">Skip to main content</a>
    @include('layouts.partials.app-header')

    {{-- The sidebar keeps its DOM (scroll position, open groups) across wire:navigate. --}}
    @persist('sidebar-'.auth()->user()->role->value)
        @include('layouts.partials.app-sidebar')
    @endpersist

    <main class="app-wrapper" id="main-content" tabindex="-1">
        <div class="app-container" data-page-content>
            @include('layouts.partials.impersonation-banner')
            @includeWhen(\App\Offline\Laptop::is(), 'layouts.partials.offline-bar')

            @if (auth()->user()->lab?->is_demo)
                <div class="alert alert-warning oto-demo-banner d-flex align-items-center gap-2 py-1 px-3 mb-3 fs-13" role="status">
                    <i class="ri-flask-line"></i>
                    <span>You're exploring the shared <strong>demo lab</strong>. Anyone can edit it, and it resets every night.</span>
                </div>
            @endif

            {{ $slot }}
        </div>
    </main>

    <footer class="footer d-flex align-items-center text-center">
        <div class="container-fluid">
            <p class="mb-0">© {{ now()->year }} OtoCloud · Manual-entry audiology workspace</p>
        </div>
    </footer>

    <div class="progress-wrap d-flex align-items-center justify-content-center cursor-pointer h-40px w-40px position-fixed" id="progress-scroll">
        <i class="ri-arrow-up-line fs-16 z-1 position-relative text-primary"></i>
    </div>

    <x-toasts />
    @stack('scripts')
</body>
</html>
