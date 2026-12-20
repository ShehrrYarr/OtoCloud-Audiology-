<!DOCTYPE html>
<html lang="en" class="h-100" data-main-layout="close-sidebar" data-nav-position="hidden" @include('layouts.partials.html-attributes')>
<head>
    @include('layouts.partials.head')
</head>
<body data-shell="public" class="bg-body">
    <div data-page-content>{{ $slot }}</div>
    <x-toasts />
</body>
</html>
