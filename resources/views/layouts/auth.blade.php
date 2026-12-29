<!DOCTYPE html>
<html lang="en" class="h-100" data-main-layout="close-sidebar" data-nav-position="hidden" @include('layouts.partials.html-attributes')>
<head>
    @include('layouts.partials.head')
</head>
<body data-shell="auth">
    <main class="account-pages" id="main-content">
        <img src="{{ asset('assets/images/auth/auth_bg.jpeg') }}" alt="" class="auth-bg light">
        <img src="{{ asset('assets/images/auth/auth_bg_dark.jpg') }}" alt="" class="auth-bg dark">
        <div class="container">
            <div class="justify-content-center row gy-0">
                <div class="col-lg-6 auth-banners">
                    <div class="bg-login card card-body m-0 h-100 border-0">
                        <img src="{{ asset('assets/images/auth/bg-img-2.webp') }}" class="img-fluid auth-banner" alt="">
                        <div class="auth-contain">
                            @isset($shop)
                                {{-- A shop's own sign-in page carries its branding. --}}
                                <div class="text-center text-white my-4 p-4">
                                    @if ($shop->logo_path)
                                        <span class="oto-shop-logo mb-4"><img src="{{ route('shop.logo') }}" alt="{{ $shop->name }} logo"></span>
                                    @endif
                                    <h3 class="text-white">{{ $shop->name }}</h3>
                                    @if ($shop->address || $shop->city)
                                        <p class="mt-3 mb-1"><i class="ri-map-pin-line me-1" aria-hidden="true"></i>{{ collect([$shop->address, $shop->city])->filter()->implode(', ') }}</p>
                                    @endif
                                    @if ($shop->phone)
                                        <p class="mb-0"><i class="ri-phone-line me-1" aria-hidden="true"></i>{{ $shop->phone }}</p>
                                    @endif
                                </div>
                            @else
                                <div class="text-center text-white my-4 p-4">
                                    <h3 class="text-white">{{ $bannerTitle ?? 'Your audiology clinic, in the cloud' }}</h3>
                                    <p class="mt-3 mb-0">{{ $bannerText ?? 'Clients, audiograms, tympanometry and printable reports — entered manually, with no hardware lock-in.' }}</p>
                                </div>
                            @endisset
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="auth-box card card-body m-0 h-100 border-0 justify-content-center">
                        <div class="mb-5 text-center">
                            @isset($shop)
                                <a href="{{ route('shop.login') }}" wire:navigate class="oto-brand justify-content-center mb-4">
                                    @if ($shop->logo_path)
                                        <span class="oto-shop-logo-sm"><img src="{{ route('shop.logo') }}" alt=""></span>
                                    @else
                                        <span class="oto-brand-mark"><x-brand-mark /></span>
                                    @endif
                                    <span class="fs-4">{{ $shop->name }}</span>
                                </a>
                            @else
                                <a href="{{ route('home') }}" wire:navigate class="oto-brand justify-content-center mb-4">
                                    <span class="oto-brand-mark"><x-brand-mark /></span>
                                    <span class="fs-4">OtoCloud</span>
                                </a>
                            @endisset
                            @isset($heading)
                                <h4 class="fw-normal mb-1">{{ $heading }}</h4>
                            @endisset
                            @isset($subheading)
                                <p class="text-muted mb-0">{{ $subheading }}</p>
                            @endisset
                        </div>

                        {{ $slot }}

                        @isset($shop)
                            <p class="text-center text-muted fs-12 mt-5 mb-0">
                                Powered by <a href="{{ route('home') }}" class="text-muted fw-semibold">OtoCloud</a>
                            </p>
                        @endisset
                    </div>
                </div>
            </div>
        </div>
    </main>

    <x-toasts />
</body>
</html>
