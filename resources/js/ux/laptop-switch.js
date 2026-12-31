/**
 * Moving to the clinic's own laptop by itself when the internet is gone.
 *
 * Only on the computer where OtoCloud for working offline is installed: a browser can't
 * find that out by itself, so it is remembered here (localStorage) when someone comes back
 * from the laptop's own OtoCloud, or by the switch under Lab settings › Offline.
 *
 * connection.js decides that the internet is gone and shows the banner; this file knows
 * whether to switch, whether something is still unsaved, and keeps a small service worker
 * (public/laptop-switch-sw.js) that also helps when the website is opened without internet.
 */
import { onLivewire } from './livewire-hooks';

const KEY = 'otocloud:this-is-the-laptop';
const HASH = '#oto-laptop';
const WORKER = '/laptop-switch-sw.js';

export const onLaptop = () => !!document.querySelector('meta[name=oto-laptop]');

/** Address of OtoCloud on the clinic's laptop; empty when this clinic has none. */
export const laptopLink = () => document.querySelector('meta[name=oto-laptop-link]')?.content ?? '';

function remembered() {
    try { return localStorage.getItem(KEY) === '1'; } catch { return false; }
}

/** Is this the computer that can move to its own OtoCloud? */
export const canSwitch = () => !onLaptop() && !!laptopLink() && remembered();

function workerUrl() {
    const base = new URL(document.querySelector('meta[name=app-base]')?.content || window.location.origin);
    return new URL(`${base.pathname.replace(/\/$/, '')}${WORKER}?link=${encodeURIComponent(laptopLink())}`, window.location.origin);
}

async function syncWorker() {
    if (!('serviceWorker' in navigator) || onLaptop()) return;
    try {
        if (canSwitch()) {
            await navigator.serviceWorker.register(workerUrl());
        } else if (!remembered()) {
            for (const registration of await navigator.serviceWorker.getRegistrations()) {
                const script = (registration.active ?? registration.waiting ?? registration.installing)?.scriptURL ?? '';
                if (script.includes(WORKER)) await registration.unregister();
            }
        }
    } catch { /* private window or an old browser: switching from an open page still works */ }
}

function remember(on) {
    try { on ? localStorage.setItem(KEY, '1') : localStorage.removeItem(KEY); } catch { /* storage is blocked */ }
    syncWorker();
}

/* ---------- what isn't saved yet ---------- */

// These save the form, or put another record in it. Sorting, searching or paging doesn't.
const REPLACES_FORM = /^(save|create|edit|select|new|cancel|done|restore|choose|open|load|clear|assign)/i;

const typed = new Map(); // field => { id: its Livewire component, at: when it was last typed in }
const failed = new Set(); // components whose last change didn't reach the website

const componentOf = (el) => el.closest('[wire\\:id]')?.getAttribute('wire:id') ?? '';

/** Fields that are sent as soon as they change (they save by themselves, or only filter a list). */
function sendsItself(el) {
    return [...el.attributes].some((a) => /^wire:model\.(.*\.)?(live|blur|change|lazy)/.test(a.name));
}

export function hasUnsaved() {
    for (const el of typed.keys()) if (!el.isConnected) typed.delete(el);
    if (typed.size || failed.size) return true;
    // Pages with their own "leave without saving?" question (report designer).
    const question = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(question);
    return question.defaultPrevented;
}

function trackUnsaved() {
    document.addEventListener('input', (event) => {
        const el = event.target;
        if (!event.isTrusted || !el.matches?.('input, textarea, select') || el.type === 'search') return;
        if (el.closest('#main-content, .modal')) typed.set(el, { id: componentOf(el), at: performance.now() });
    }, true);

    document.addEventListener('livewire:navigated', () => { typed.clear(); failed.clear(); });

    onLivewire((Livewire) => {
        Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
            const calls = (commit.calls ?? []).map((call) => call.method).filter((m) => !m.startsWith('$') && !m.startsWith('__'));
            const changes = calls.length > 0 || Object.keys(commit.updates ?? {}).length > 0;

            const sent = performance.now();
            succeed(() => {
                failed.delete(component.id);
                const replaced = calls.some((m) => REPLACES_FORM.test(m));
                // After the page is updated: a refused form ("is required") is still unsaved.
                setTimeout(() => {
                    const refused = !!component.el.querySelector('.is-invalid');
                    for (const [el, { id, at }] of typed) {
                        if (!el.isConnected || (id === component.id && at <= sent && (sendsItself(el) || (replaced && !refused)))) typed.delete(el);
                    }
                }, 50);
            });
            fail(() => { if (changes) failed.add(component.id); });
        });
    });
}

/* ---------- the switch under Lab settings › Offline ---------- */

export function laptopSwitch() {
    return {
        on: remembered(),
        toggle() {
            this.on = !this.on;
            remember(this.on);
        },
    };
}

export function initLaptopSwitch() {
    if (onLaptop()) return;
    // Back from the laptop's own OtoCloud ("Continue on the website"): so this is that computer.
    if (window.location.hash === HASH) {
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
        try { localStorage.setItem(KEY, '1'); } catch { /* storage is blocked */ }
    }
    trackUnsaved();
    syncWorker();
    document.addEventListener('livewire:navigated', syncWorker);
}
