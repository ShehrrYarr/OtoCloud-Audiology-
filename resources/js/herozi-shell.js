/**
 * SPA-safe replacement for Herozi's layout.js / sidebar.js / app.js.
 *
 * Herozi's own scripts initialise on DOMContentLoaded and declare top-level
 * `const`s, so they break (or double-bind) under Livewire `wire:navigate`.
 * This module binds every listener ONCE via event delegation on `document`
 * and re-applies the per-page bits (html attributes, tooltips, simplebar)
 * after each navigation swap.
 */

const STORAGE_PREFIX = 'otocloud:';

// Defaults mirror Herozi's layout-default.js; keys are <html> attributes.
const LAYOUT_DEFAULTS = {
    'data-main-layout': 'vertical',
    'data-bs-theme': 'light',
    'data-theme-color': 'primary',
    'data-sidebar': 'light-sidebar',
    'data-nav-position': 'sticky',
    'data-nav-type': 'default',
    'data-font-heading': 'Poppins',
    'data-font-body': 'Inter',
    'data-font-size': 'md',
    'data-layout-rounded': 'md',
    'data-layout-container': 'fluid',
    dir: 'ltr',
};

// Auth/landing pages force their own layout regardless of stored prefs.
const AUTH_OVERRIDES = {
    'data-main-layout': 'close-sidebar',
    'data-nav-position': 'hidden',
};

const store = {
    get: (key) => sessionStorage.getItem(STORAGE_PREFIX + key),
    set: (key, value) => sessionStorage.setItem(STORAGE_PREFIX + key, value),
};

function shellType() {
    // Read from <body>, which is swapped on navigation (the <html> element is not).
    return document.body?.dataset.shell || 'app';
}

function resolvedTheme(theme) {
    if (theme !== 'auto') return theme;
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

/** Lab admins choose top bar or sidebar; the server renders <body data-layout> from a cookie. */
const LAYOUT_COOKIE = 'otocloud_layout';

function usesTopBar() {
    return shellType() === 'app' && document.body?.dataset.layout === 'topbar';
}

function setLabLayout(value) {
    if (value !== 'topbar' && value !== 'sidebar') return;
    // Scoped to the app's own path, so other apps on the same host never see it.
    const path = new URL(document.querySelector('meta[name=app-base]')?.content || location.origin).pathname || '/';
    document.cookie = `${LAYOUT_COOKIE}=${value}; path=${path}; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
    document.body.dataset.layout = value;
    applyLayoutAttributes();
}

function responsiveLayout(stored) {
    if (stored === 'horizontal') return stored;
    if (window.innerWidth < 769) return 'close-sidebar';
    if (window.innerWidth < 1250 && stored === 'vertical') return 'small-icon';
    return stored;
}

export function applyLayoutAttributes() {
    const html = document.documentElement;
    const isAuth = shellType() !== 'app';

    for (const [attr, fallback] of Object.entries(LAYOUT_DEFAULTS)) {
        let value = store.get(attr) || fallback;
        if (attr === 'data-bs-theme') value = resolvedTheme(value);
        if (attr === 'data-main-layout') value = usesTopBar() ? 'horizontal' : responsiveLayout(value === 'horizontal' ? 'vertical' : value);
        if (attr === 'data-nav-position' && usesTopBar()) value = 'static';
        if (isAuth && AUTH_OVERRIDES[attr]) value = AUTH_OVERRIDES[attr];
        if (html.getAttribute(attr) !== value) html.setAttribute(attr, value);
    }
}

function setLayoutPref(attr, value) {
    store.set(attr, value);
    applyLayoutAttributes();
}

function hidePreloader() {
    document.getElementById('preloader')?.classList.add('hidden');
}

function initSimpleBar() {
    if (!window.SimpleBar) return;
    document.querySelectorAll('[data-simplebar]').forEach((el) => {
        if (!window.SimpleBar.instances.get(el)) new window.SimpleBar(el);
    });
}

/** Tooltips/popovers are per-element instances: dispose before a swap, create after. */
function initBootstrapWidgets() {
    if (!window.bootstrap) return;
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        window.bootstrap.Tooltip.getOrCreateInstance(el);
    });
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => {
        window.bootstrap.Popover.getOrCreateInstance(el);
    });
}

function disposeBootstrapWidgets() {
    if (!window.bootstrap) return;
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        window.bootstrap.Tooltip.getInstance(el)?.dispose();
    });
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => {
        window.bootstrap.Popover.getInstance(el)?.dispose();
    });
    // An open modal/offcanvas leaves a backdrop + body class behind if we navigate away.
    document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop').forEach((el) => el.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');
}

/** Keep the parent group of the active link open (wire:current marks the link). */
function syncSidebarOpenState() {
    document.querySelectorAll('.main-menu').forEach((menu) => {
        menu.querySelectorAll('.side-menu__item.active[href]').forEach((link) => {
            let group = link.closest('.slide-menu');
            while (group) {
                group.parentElement.classList.add('open-menu');
                group.previousElementSibling?.classList.add('active');
                group = group.parentElement.closest('.slide-menu');
            }
        });
    });
}

let delegatedBound = false;

function bindDelegatedListeners() {
    if (delegatedBound) return;
    delegatedBound = true;

    document.addEventListener('click', (event) => {
        const target = event.target;

        // Desktop sidebar collapse/expand.
        if (target.closest('.sidebar-toggle')) {
            const current = document.documentElement.getAttribute('data-main-layout');
            setLayoutPref('data-main-layout', current === 'small-icon' ? 'vertical' : 'small-icon');
            return;
        }

        // Sidebar group expand/collapse (items with a submenu).
        const groupLink = target.closest('.main-menu .slide > a.side-menu__item');
        if (groupLink && groupLink.nextElementSibling?.classList.contains('slide-menu')) {
            event.preventDefault();
            const item = groupLink.parentElement;
            item.parentElement.querySelectorAll(':scope > .slide').forEach((sibling) => {
                if (sibling !== item) sibling.classList.remove('open-menu');
            });
            item.classList.toggle('open-menu');
            return;
        }

        // Menu layout (lab admin user menu): <button data-layout-set="topbar|sidebar">.
        const layoutButton = target.closest('[data-layout-set]');
        if (layoutButton) {
            setLabLayout(layoutButton.dataset.layoutSet);
            return;
        }

        // Theme buttons: <button data-theme-set="light|dark|auto">.
        const themeButton = target.closest('[data-theme-set]');
        if (themeButton) {
            setLayoutPref('data-bs-theme', themeButton.dataset.themeSet);
            return;
        }

        // Password visibility toggle (Herozi markup: .toggle-password inside .input-group).
        const toggle = target.closest('.toggle-password');
        if (toggle) {
            event.preventDefault();
            const input = toggle.closest('.input-group')?.querySelector('input');
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            const icon = toggle.querySelector('i');
            icon?.classList.toggle('ri-eye-line', show);
            icon?.classList.toggle('ri-eye-off-line', !show);
            toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            return;
        }

        // Fullscreen toggle.
        if (target.closest('#fullscreen-button')) {
            toggleFullscreen();
            return;
        }

        // Scroll-to-top button.
        if (target.closest('#progress-scroll')) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    // Close the mobile offcanvas sidebar after choosing a link.
    document.addEventListener('click', (event) => {
        const link = event.target.closest('#smallScreenSidebar a[href]:not([href="#!"])');
        if (link && window.bootstrap) {
            window.bootstrap.Offcanvas.getInstance(document.getElementById('smallScreenSidebar'))?.hide();
        }
    });

    // Alt+Enter toggles fullscreen wherever the top bar's fullscreen button is (even in text boxes).
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.repeat) return;
        if (!document.getElementById('fullscreen-button')) return;
        event.preventDefault();
        toggleFullscreen();
    });
    document.addEventListener('fullscreenchange', syncFullscreenButton);

    window.addEventListener('scroll', () => {
        const wrap = document.getElementById('progress-scroll');
        if (wrap) wrap.classList.toggle('active-progress', window.scrollY > 50);
    }, { passive: true });

    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(applyLayoutAttributes, 150);
    });

    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyLayoutAttributes);
}

function toggleFullscreen() {
    if (document.fullscreenElement) document.exitFullscreen?.();
    else document.documentElement.requestFullscreen?.().catch(() => {});
}

/** Button label, tooltip and icon follow the fullscreen state (the header is re-rendered on navigation). */
function syncFullscreenButton() {
    const button = document.getElementById('fullscreen-button');
    if (!button) return;
    const on = Boolean(document.fullscreenElement);
    const label = on ? 'Exit fullscreen' : 'Fullscreen';
    button.title = `${label} (Alt+Enter)`;
    button.setAttribute('aria-pressed', on ? 'true' : 'false');
    button.setAttribute('aria-keyshortcuts', 'Alt+Enter');
    const text = button.querySelector('.visually-hidden');
    if (text) text.textContent = label;
    const icon = button.querySelector('i');
    icon?.classList.toggle('ri-fullscreen-line', !on);
    icon?.classList.toggle('ri-fullscreen-exit-line', on);
}

function afterPageReady() {
    syncFullscreenButton();
    applyLayoutAttributes();
    initSimpleBar();
    initBootstrapWidgets();
    syncSidebarOpenState();
    hidePreloader();
}

export function bootHeroziShell() {
    bindDelegatedListeners();

    // Apply attributes as early as possible on a hard load.
    applyLayoutAttributes();

    document.addEventListener('livewire:navigating', (event) => {
        disposeBootstrapWidgets();
        // Livewire replaces <html> attributes with the server's on swap; re-apply in the
        // same tick so the theme/sidebar never flashes back to defaults. The server's
        // "vertical" may already have been styled by then (phones: 240px sidebar margin),
        // so switch Herozi's margin transitions off for this step or it slides back visibly.
        event.detail?.onSwap?.(() => {
            const moving = document.querySelectorAll('.app-wrapper, .app-sidebar, .app-header, .footer');
            moving.forEach((el) => { el.style.transition = 'none'; });
            applyLayoutAttributes();
            requestAnimationFrame(() => requestAnimationFrame(() => moving.forEach((el) => { el.style.transition = ''; })));
        });
    });

    document.addEventListener('livewire:navigated', afterPageReady);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', afterPageReady, { once: true });
    } else {
        afterPageReady();
    }
}
