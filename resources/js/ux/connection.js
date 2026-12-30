/**
 * Connection banner.
 *
 * Slow: the app times its own requests (Livewire updates and page navigations).
 * If 3 of the last 5 took over 3 s, or one took over 8 s, an amber banner asks
 * the user to move to a better network. It hides again once 3 requests in a row
 * come back quickly. Where the browser reports a 2G connection, that counts too
 * (its "3g" estimate is too noisy: Chrome reports it on ordinary broadband).
 * The user can dismiss it for 10 minutes.
 *
 * Offline: a red banner while the browser is offline or requests can't reach
 * the server at all; it clears on the next successful request or `online` event.
 */
import { onLivewire } from './livewire-hooks';

const SLOW_MS = 3000;
const VERY_SLOW_MS = 8000;
const FAST_MS = 1500;
const WINDOW = 5;
const SLOW_NEEDED = 3;
const FAST_NEEDED = 3;
const SNOOZE_MS = 10 * 60 * 1000;
const SNOOZE_KEY = 'otocloud:slow-banner-snoozed-until';

// OtoCloud on a clinic's laptop needs no internet, so the browser's own "offline" says nothing there.
const onLaptop = () => !!document.querySelector('meta[name=oto-laptop]');

const state = { samples: [], slowByTiming: false, offline: !navigator.onLine && !onLaptop() };

const MESSAGES = {
    offline: {
        icon: 'ri-wifi-off-line',
        text: '<strong>You\'re offline.</strong> Changes won\'t save until you reconnect.',
    },
    slow: {
        icon: 'ri-signal-wifi-error-line',
        text: '<strong>Your internet connection is slow.</strong> Please connect to a better network for the best performance.',
    },
};

/** Clinics with an offline laptop are pointed to it. */
function offlineText() {
    if (onLaptop()) return '<strong>OtoCloud on this laptop is not answering.</strong> Open OtoCloud from the desktop icon.';
    const link = document.querySelector('meta[name=oto-laptop-link]')?.content;
    return MESSAGES.offline.text + (link ? ` <a href="${link}">Continue on the clinic's laptop</a>` : '');
}

function networkHintSlow() {
    if (onLaptop()) return false;
    const c = navigator.connection;
    return !!c && ['slow-2g', '2g'].includes(c.effectiveType);
}

function snoozed() {
    return Number(sessionStorage.getItem(SNOOZE_KEY) ?? 0) > Date.now();
}

function current() {
    if (state.offline) return 'offline';
    if ((state.slowByTiming || networkHintSlow()) && !snoozed()) return 'slow';
    return null;
}

function banner() {
    let el = document.getElementById('oto-connection');
    if (!el) {
        el = document.createElement('div');
        el.id = 'oto-connection';
        el.className = 'oto-conn';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.addEventListener('click', (event) => {
            if (!event.target.closest('[data-conn-dismiss]')) return;
            sessionStorage.setItem(SNOOZE_KEY, String(Date.now() + SNOOZE_MS));
            render();
        });
        document.body.appendChild(el);
    }
    return el;
}

function render() {
    const kind = current();
    const el = banner();
    if (el.dataset.kind === (kind ?? '')) return;
    el.dataset.kind = kind ?? '';
    document.documentElement.classList.toggle('oto-conn-shown', !!kind);
    if (!kind) {
        el.classList.remove('is-shown');
        return;
    }
    const { icon } = MESSAGES[kind];
    const text = kind === 'offline' ? offlineText() : MESSAGES[kind].text;
    el.innerHTML = `<i class="${icon}" aria-hidden="true"></i><span>${text}</span>`
        + (kind === 'slow' ? '<button type="button" class="btn-close btn-close-sm" data-conn-dismiss data-no-busy aria-label="Dismiss"></button>' : '');
    el.className = `oto-conn oto-conn-${kind} is-shown`;
}

function record(ms) {
    state.samples.push(ms);
    if (state.samples.length > WINDOW) state.samples.shift();

    const slowCount = state.samples.filter((s) => s > SLOW_MS).length;
    const recent = state.samples.slice(-FAST_NEEDED);
    if (ms > VERY_SLOW_MS || slowCount >= SLOW_NEEDED) {
        state.slowByTiming = true;
    } else if (state.slowByTiming && recent.length === FAST_NEEDED && recent.every((s) => s < FAST_MS)) {
        state.slowByTiming = false;
    }
    render();
}

let probeTimer = 0;

/** While offline, ask the server every 10 s whether it can be reached again. */
function probe() {
    clearTimeout(probeTimer);
    if (!state.offline) return;
    probeTimer = setTimeout(async () => {
        try {
            // The app may live under a sub-path (e.g. /oca), so ask its own health check.
            const base = document.querySelector('meta[name=app-base]')?.content ?? '';
            const response = await fetch(`${base}/up`, { method: 'HEAD', cache: 'no-store', credentials: 'same-origin' });
            if (response.ok) return setOffline(false);
        } catch { /* still offline */ }
        probe();
    }, 10000);
}

function setOffline(offline) {
    if (state.offline === offline) return;
    state.offline = offline;
    probe();
    render();
}

/** For tests and manual checks in the console: `otoConnection.simulate('slow' | 'offline' | null)`. */
function simulate(kind) {
    sessionStorage.removeItem(SNOOZE_KEY);
    state.offline = kind === 'offline';
    state.slowByTiming = kind === 'slow';
    render();
}

export function initConnection() {
    window.otoConnection = { simulate, state };

    onLivewire((Livewire) => {
        Livewire.hook('request', ({ succeed, fail }) => {
            const started = performance.now();
            succeed(() => { setOffline(false); record(performance.now() - started); });
            fail(({ status, content }) => {
                // fetch() itself failed: no connection to the server.
                if (status === 503 && content === null) setOffline(true);
                else record(performance.now() - started);
            });
        });
    });

    let navStarted = 0;
    document.addEventListener('livewire:navigate', () => { navStarted = performance.now(); });
    document.addEventListener('livewire:navigated', () => {
        if (navStarted) record(performance.now() - navStarted);
        navStarted = 0;
        delete banner().dataset.kind; // the body was swapped: rebuild the banner
        render();
    });

    window.addEventListener('online', () => setOffline(false));
    window.addEventListener('offline', () => { if (!onLaptop()) setOffline(true); });
    navigator.connection?.addEventListener?.('change', render);

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render, { once: true });
    else render();
}
