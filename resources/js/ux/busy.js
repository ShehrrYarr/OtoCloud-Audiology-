/**
 * Click feedback: the exact button or link that was clicked shows a spinner at
 * once and is locked until its work is done, so nothing runs twice.
 *
 *  - wire:click / wire:submit / Alpine `$wire.…()` → until that component's request returns
 *  - wire:navigate links → until the next page is swapped in
 *  - ordinary links and form posts → until the browser leaves the page
 *  - `otoConfirm(…).then(ok => ok && $wire.x())` → spinner starts when the user confirms
 *
 * Opt out with `data-no-busy` on the element or an ancestor.
 */
import { onLivewire } from './livewire-hooks';

const BUSY = 'oto-busy';
const SAFETY_MS = { wire: 60000, navigate: 60000, page: 0 };
const UNBOUND_MS = 1500;

/** @type {Set<{el: HTMLElement, kind: string, componentId: ?string, bound: boolean, timer: number}>} */
const pending = new Set();
let confirmTrigger = null;

const attr = (el, name) => el.getAttribute(name) ?? '';
const hasAttrStarting = (el, prefix) => [...el.attributes].some((a) => a.name.startsWith(prefix));
const wireClick = (el) => [...el.attributes].find((a) => a.name.startsWith('wire:click'))?.value ?? null;
const alpineClick = (el) => [...el.attributes].find((a) => a.name.startsWith('x-on:click') || a.name.startsWith('@click'))?.value ?? '';

/** What kind of work a click on `el` starts, or null for purely client-side clicks. */
function classify(el, event) {
    if (el.closest('[data-no-busy]')) return null;
    // Dropdowns, modals, tabs and collapses open in the browser; tooltips don't change what a click does.
    if (el.matches('[data-bs-dismiss], [aria-disabled="true"], :disabled')) return null;
    if (el.matches('[data-bs-toggle]:not([data-bs-toggle=tooltip]):not([data-bs-toggle=popover])')) return null;

    const click = wireClick(el);
    if (click !== null) {
        return /^\s*\$(dispatch|js|el|wire\.\$?dispatch)/.test(click) ? null : 'wire';
    }

    const alpine = alpineClick(el);
    if (alpine.includes('otoConfirm')) return 'confirm';
    if (alpine.includes('$wire.')) return 'wire';

    if (el.matches('a[href]')) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return null;
        const href = attr(el, 'href');
        if (el.target === '_blank' || el.hasAttribute('download') || el.hasAttribute('data-download')) return null;
        if (!href || href.startsWith('#') || /^(mailto|tel|javascript):/i.test(href)) return null;
        let url;
        try { url = new URL(href, location.href); } catch { return null; }
        if (url.origin !== location.origin) return null;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return null;
        return hasAttrStarting(el, 'wire:navigate') ? 'navigate' : 'page';
    }

    if (el.matches('button, input[type=submit]')) {
        const type = (attr(el, 'type') || 'submit').toLowerCase();
        const form = el.form;
        if (type !== 'submit' || !form) return null;
        // An invalid form never submits: the browser shows its own message instead.
        if (!el.hasAttribute('formnovalidate') && !form.noValidate && !form.checkValidity()) return null;
        return hasAttrStarting(form, 'wire:submit') ? 'wire' : 'page';
    }

    return null;
}

function componentIdOf(el) {
    return el.closest('[wire\\:id]')?.getAttribute('wire:id') ?? null;
}

function show(el) {
    if (el.classList.contains(BUSY)) return;
    const rect = el.getBoundingClientRect();
    const inline = rect.width > 220 || rect.height > 56 || !el.matches('button, a, input');
    el.style.setProperty('--oto-spin-color', getComputedStyle(el).color);
    el.classList.add(BUSY);
    if (inline) el.classList.add('oto-busy-inline');
    el.setAttribute('aria-busy', 'true');
    const spinner = document.createElement('span');
    spinner.className = 'oto-spinner';
    spinner.setAttribute('aria-hidden', 'true');
    el.appendChild(spinner);
    if ('disabled' in el && !el.disabled) {
        el.dataset.otoLocked = '1';
        el.disabled = true;
    }
}

function hide(el) {
    el.classList.remove(BUSY, 'oto-busy-inline');
    el.removeAttribute('aria-busy');
    el.querySelectorAll(':scope > .oto-spinner').forEach((s) => s.remove());
    if (el.dataset.otoLocked) {
        el.disabled = false;
        delete el.dataset.otoLocked;
    }
}

function release(entry) {
    clearTimeout(entry.timer);
    pending.delete(entry);
    hide(entry.el);
}

/** Start the spinner on `el` for work of the given kind. */
export function track(el, kind = 'wire') {
    if (!el || !el.isConnected) return;
    for (const entry of pending) if (entry.el === el) return;

    const entry = { el, kind, componentId: componentIdOf(el), bound: false, timer: 0 };
    pending.add(entry);
    // Visuals and the lock go on after the click has been handled (a button disabled
    // mid-dispatch would swallow its own click or form submission).
    setTimeout(() => entry.el.isConnected && pending.has(entry) && show(entry.el), 0);

    if (kind === 'wire') {
        // Nothing reached the server (e.g. an Alpine guard said no): don't spin forever.
        entry.timer = setTimeout(() => !entry.bound && release(entry), UNBOUND_MS);
    } else if (SAFETY_MS[kind]) {
        entry.timer = setTimeout(() => release(entry), SAFETY_MS[kind]);
    }
}

export function releaseAll(kind = null) {
    for (const entry of [...pending]) if (!kind || entry.kind === kind) release(entry);
    document.querySelectorAll(`.${BUSY}`).forEach(hide);
}

/** `otoConfirm` wrapper: the spinner starts on the clicked button once the user says yes. */
export function withConfirmTracking(confirm) {
    return (...args) => {
        const trigger = confirmTrigger;
        confirmTrigger = null;
        return confirm(...args).then((ok) => {
            if (ok && trigger?.isConnected) track(trigger, 'wire');
            return ok;
        });
    };
}

export function initBusy() {
    document.addEventListener('click', (event) => {
        const el = event.target.closest?.('a[href], button, input[type=submit], [wire\\:click]');
        if (!el) return;
        const kind = classify(el, event);
        if (kind === 'confirm') confirmTrigger = el;
        else if (kind) track(el, kind);
    }, true);

    onLivewire((Livewire) => {
        Livewire.hook('commit', ({ component, respond, fail }) => {
            const mine = [...pending].filter((e) => e.kind === 'wire' && !e.bound && e.componentId === component.id);
            if (!mine.length) return;
            mine.forEach((e) => { e.bound = true; clearTimeout(e.timer); });
            // Release before Livewire morphs the DOM, so the server's own disabled state wins.
            const done = () => mine.forEach((e) => pending.has(e) && release(e));
            respond(done);
            fail(done);
        });
    });

    document.addEventListener('livewire:navigated', () => releaseAll());
    // A cancelled visit (e.g. "leave with unsaved changes?" → Cancel) never navigates.
    document.addEventListener('livewire:navigate', (event) => {
        queueMicrotask(() => event.defaultPrevented && releaseAll('navigate'));
    });
    // Back/forward cache restores the old page with its spinners frozen.
    window.addEventListener('pageshow', (event) => event.persisted && releaseAll());
}
