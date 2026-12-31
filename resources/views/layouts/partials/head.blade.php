<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="app-base" content="{{ rtrim(url('/'), '/') }}">
@if (\App\Offline\Laptop::is())
<meta name="oto-laptop" content="1">
@elseif (auth()->user()?->isLabAdmin() && \App\Models\OfflineClinic::where('lab_id', auth()->user()->lab_id)->whereNotNull('last_sync_at')->exists())
<meta name="oto-laptop-link" content="{{ config('otocloud.offline.link') }}">
@endif
<title>{{ isset($title) && $title ? $title.' · ' : '' }}OtoCloud</title>
<meta name="description" content="OtoCloud — cloud audiology workspace: clients, audiograms, tympanometry and printable clinical reports.">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

{{-- Apply the stored light/dark choice and the screen-size sidebar mode before first paint
     (runs once per hard load; resources/js/herozi-shell.js keeps both up to date afterwards).
     Without the sidebar part, phones briefly show the desktop sidebar margin while scripts load. --}}
<script data-navigate-once>
    (function () {
        try {
            var h = document.documentElement;
            var t = sessionStorage.getItem('otocloud:data-bs-theme');
            if (t === 'auto') t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            if (t) h.setAttribute('data-bs-theme', t);

            // Only the app shell's sidebar layout ("vertical" from the server); auth pages and the top bar are fixed.
            if (h.getAttribute('data-main-layout') === 'vertical') {
                var stored = sessionStorage.getItem('otocloud:data-main-layout') || 'vertical';
                if (stored === 'horizontal') stored = 'vertical';
                if (innerWidth < 769) stored = 'close-sidebar';
                else if (innerWidth < 1250 && stored === 'vertical') stored = 'small-icon';
                h.setAttribute('data-main-layout', stored);
            }
        } catch (e) {}
    })();
</script>

{{-- Herozi compiled theme (identical on every page, so wire:navigate keeps them loaded). --}}
<link rel="stylesheet" href="{{ asset('assets/libs/simplebar/simplebar.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/icons.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/libs/sweetalert2/sweetalert2.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/libs/air-datepicker/air-datepicker.css') }}">
<link rel="stylesheet" href="{{ asset('assets/libs/choices.js/public/assets/styles/choices.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}" id="bootstrap-style">
<link rel="stylesheet" href="{{ asset('assets/css/app.min.css') }}" id="app-style">
<link rel="stylesheet" href="{{ asset('assets/css/custom.min.css') }}" id="custom-style">

<script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/simplebar/simplebar.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/sweetalert2/sweetalert2.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/air-datepicker/air-datepicker.js') }}" defer></script>
<script src="{{ asset('assets/libs/choices.js/public/assets/scripts/choices.min.js') }}" defer></script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@stack('head')
