@php($user = auth()->user())
<header class="app-header">
    <div class="container-fluid">
        <div class="nav-header">
            <div class="header-left hstack gap-3">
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

            <div class="header-right hstack gap-3">
                <div class="hstack gap-0 gap-sm-1">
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
                    <button type="button" id="fullscreen-button" class="btn icon-btn btn-text-primary rounded-circle d-none d-sm-block">
                        <span class="visually-hidden">Toggle fullscreen</span>
                        <i class="ri-fullscreen-line fs-16"></i>
                    </button>
                </div>

                <div class="dropdown profile-dropdown features-dropdown">
                    <button type="button" id="accountNavbarDropdown" class="btn profile-btn shadow-none px-0 hstack gap-0 gap-sm-3"
                            data-bs-toggle="dropdown" aria-expanded="false" data-bs-auto-close="outside">
                        <span class="avatar-item avatar avatar-title bg-primary-subtle text-primary fw-semibold">{{ $user->initials() }}</span>
                        <span>
                            <span class="h6 d-none d-xl-inline-block text-start fw-semibold mb-0">{{ $user->name }}</span>
                            <span class="d-none d-xl-block fs-12 text-start text-muted">{{ $user->role->label() }}</span>
                        </span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" aria-labelledby="accountNavbarDropdown">
                        <div class="dropdown-header">
                            <div class="fw-semibold text-body">{{ $user->name }}</div>
                            <div class="fs-12 text-muted text-truncate">{{ $user->email ?? \App\Support\Identifiers::formatPhone($user->phone) ?? \App\Support\Identifiers::formatCnic($user->cnic) }}</div>
                        </div>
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
