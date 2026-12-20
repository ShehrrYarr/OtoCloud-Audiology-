<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ isset($title) && $title ? $title.' · ' : '' }}OtoCloud</title>
<meta name="description" content="OtoCloud — cloud audiology workspace: clients, audiograms, tympanometry and printable clinical reports.">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

{{-- Apply the stored light/dark choice before first paint (runs once per hard load). --}}
<script data-navigate-once>
    (function () {
        try {
            var t = sessionStorage.getItem('otocloud:data-bs-theme');
            if (t === 'auto') t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            if (t) document.documentElement.setAttribute('data-bs-theme', t);
        } catch (e) {}
    })();
</script>

{{-- Herozi compiled theme (identical on every page, so wire:navigate keeps them loaded). --}}
<link rel="stylesheet" href="{{ asset('assets/libs/simplebar/simplebar.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/icons.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/libs/sweetalert2/sweetalert2.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/libs/air-datepicker/air-datepicker.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}" id="bootstrap-style">
<link rel="stylesheet" href="{{ asset('assets/css/app.min.css') }}" id="app-style">
<link rel="stylesheet" href="{{ asset('assets/css/custom.min.css') }}" id="custom-style">

<script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/simplebar/simplebar.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/sweetalert2/sweetalert2.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/air-datepicker/air-datepicker.js') }}" defer></script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@stack('head')
