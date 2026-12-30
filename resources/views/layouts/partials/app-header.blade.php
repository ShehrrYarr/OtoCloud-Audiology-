@php($user = auth()->user())
<header class="app-header">
    <div class="container-fluid">
        <div class="nav-header">
            @if ($user->isLabAdmin())
                <div class="header-left oto-only-topbar hstack gap-3 flex-grow-1 min-w-0">
                    @include('layouts.partials.app-topnav')
                </div>
            @endif
            <div class="header-left oto-only-sidebar hstack gap-3">
                <button type="button" class="btn btn-light-light icon-btn sidebar-toggle d-none d-md-block" aria-controls="sidebarMenu">
                    <span class="visually-hidden">Toggle sidebar</span>
                    <i class="ri-menu-2-fill"></i>
                </button>
                <button class="btn btn-light-light icon-btn d-md-none small-screen-toggle" id="smallScreenSidebarLabel" type="button"
                        data-bs-toggle="offcanvas" data-bs-target="#smallScreenSidebar" aria-controls="smallScreenSidebar">
                    <span class="visually-hidden">Open menu</span>
                    <i class="ri-arrow-right-fill"></i>
                </button>
                @if ($user->lab)
                    <div class="d-none d-sm-flex flex-column lh-sm">
                        <span class="fw-semibold">{{ $user->lab->name }}</span>
                        <span class="fs-12 text-muted">{{ $user->isCustomer() ? 'Patient portal' : 'Lab code '.$user->lab->code }}</span>
                    </div>
                @else
                    <span class="badge bg-dark-subtle text-dark-emphasis d-none d-sm-inline-block">Platform operations</span>
                @endif
            </div>

            <div class="header-right hstack gap-3 flex-shrink-0">
                <div class="hstack gap-0 gap-sm-1">
                    @if ($user->isLabAdmin() && ($waiting = \App\Models\DeviceTest::waiting()->count()))
                        <a href="{{ route('lab.device-tests') }}" wire:navigate class="btn btn-sm text-warning-emphasis bg-warning-subtle me-1"
                           aria-label="{{ $waiting }} device {{ Str::plural('test', $waiting) }} waiting for a client">
                            <i class="ri-usb-line me-1" aria-hidden="true"></i>{{ $waiting }} <span class="d-none d-lg-inline">waiting</span>
                        </a>
                    @endif
                    @if ($user->isLabAdmin() && ($settings = \App\Support\Navigation::topBar($user)['settings']))
                        <a href="{{ route($settings['route']) }}" wire:navigate title="{{ $settings['label'] }}" aria-label="{{ $settings['label'] }}"
                           @class(['btn icon-btn btn-text-primary rounded-circle oto-only-topbar', 'active bg-primary-subtle' => $settings['active']]) @if ($settings['active']) aria-current="page" @endif>
                            <i class="ri-settings-3-line fs-16"></i>
                        </a>
                    @endif
                    <div class="dropdown">
                        <button type="button" class="btn icon-btn btn-text-primary rounded-circle" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="visually-hidden">Theme</span>
                            <i class="ri-contrast-2-line fs-16"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <button type="button" class="dropdown-item" data-theme-set="light"><i class="ri-sun-line me-2"></i>Light</button>
                            <button type="button" class="dropdown-item" data-theme-set="dark"><i class="ri-moon-line me-2"></i>Dark</button>
                            <button type="button" class="dropdown-item" data-theme-set="auto"><i class="ri-computer-line me-2"></i>System</button>
                        </div>
                    </div>
                    <button type="button" id="fullscreen-button" class="btn icon-btn btn-text-primary rounded-circle d-none d-sm-block"
                            title="Fullscreen (Alt+Enter)" aria-pressed="false" aria-keyshortcuts="Alt+Enter">
                        <span class="visually-hidden">Fullscreen</span>
                        <i class="ri-fullscreen-line fs-16"></i>
                    </button>
                </div>

                <div class="dropdown profile-dropdown features-dropdown">
                    <button type="button" id="accountNavbarDropdown" class="btn profile-btn shadow-none px-0 hstack gap-0 gap-sm-3"
                            data-bs-toggle="dropdown" aria-expanded="false" data-bs-auto-close="outside">
                        <span class="visually-hidden">Account menu:</span>
                        <span class="avatar-item avatar avatar-title bg-primary-subtle text-primary fw-semibold" aria-hidden="true">{{ $user->initials() }}</span>
                        <span>
                            <span class="visually-hidden d-xl-none">{{ $user->name }}</span>
                            <span class="h6 d-none d-xl-inline-block text-start fw-semibold mb-0">{{ $user->name }}</span>
                            <span class="d-none d-xl-block fs-12 text-start text-muted">{{ $user->role->label() }}</span>
                        </span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" aria-labelledby="accountNavbarDropdown">
                        <div class="dropdown-header">
                            <div class="fw-semibold text-body">{{ $user->name }}</div>
                            <div class="fs-12 text-muted text-truncate">{{ $user->email ?? \App\Support\Identifiers::formatPhone($user->phone) ?? \App\Support\Identifiers::formatCnic($user->cnic) }}</div>
                        </div>
                        @if ($user->lab)
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-header oto-user-lab">
                                <div class="fw-semibold text-body text-wrap">{{ $user->lab->name }}</div>
                                <div class="fs-12 text-muted">{{ $user->isCustomer() ? 'Patient portal' : 'Lab code '.$user->lab->code }}</div>
                            </div>
                        @endif
                        @if ($user->isLabAdmin())
                            <div class="dropdown-divider"></div>
                            <h6 class="dropdown-header">Menu layout</h6>
                            <button type="button" class="dropdown-item oto-layout-option" data-layout-set="topbar">
                                <i class="ri-layout-top-2-line me-2"></i>Top bar<i class="ri-check-line ms-auto oto-layout-check"></i>
                            </button>
                            <button type="button" class="dropdown-item oto-layout-option" data-layout-set="sidebar">
                                <i class="ri-layout-left-2-line me-2"></i>Sidebar<i class="ri-check-line ms-auto oto-layout-check"></i>
                            </button>
                        @endif
                        <div class="dropdown-divider"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger"><i class="ri-logout-box-r-line me-2"></i>Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>
