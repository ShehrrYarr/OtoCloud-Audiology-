/**
 * "Saving… / ✓ Saved" next to panels that save as you type or click
 * (session details, audiogram chart, tympanometry, extended tests).
 *
 * Put `<span data-save-status></span>` inside the Livewire component. Requests
 * that only change what is shown can be listed in `data-save-ignore`
 * (property or method names, comma separated).
 */
import { onLivewire } from './livewire-hooks';

const SAVED_MS = 2500;

function statusFor(component) {
    const root = component.el;
    // The component's own status element, not one inside a nested component.
    return [...root.querySelectorAll('[data-save-status]')].find((el) => el.closest('[wire\\:id]') === root) ?? null;
}

function isSave(commit, ignore) {
    const updated = Object.keys(commit.updates ?? {}).map((key) => key.split('.')[0]);
    const called = (commit.calls ?? []).map((call) => call.method).filter((m) => !m.startsWith('$') && !m.startsWith('__'));
    return [...updated, ...called].some((name) => !ignore.includes(name));
}

function render(el, state) {
    clearTimeout(el._otoTimer);
    el.dataset.state = state;
    el.setAttribute('role', 'status');
    el.innerHTML = {
        saving: '<span class="oto-save-spin" aria-hidden="true"></span>Saving…',
        saved: '<i class="ri-check-line" aria-hidden="true"></i>Saved',
        failed: '<i class="ri-error-warning-line" aria-hidden="true"></i>Not saved — check your connection',
    }[state];
    if (state === 'saved') {
        el._otoTimer = setTimeout(() => { el.dataset.state = ''; el.innerHTML = ''; }, SAVED_MS);
    }
}

export function initSaveStatus() {
    onLivewire((Livewire) => {
        Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
            const el = statusFor(component);
            if (!el) return;
            const ignore = (el.dataset.saveIgnore ?? '').split(',').map((s) => s.trim()).filter(Boolean);
            if (!isSave(commit, ignore)) return;

            render(el, 'saving');
            succeed(() => el.isConnected && render(el, 'saved'));
            fail(() => el.isConnected && render(el, 'failed'));
        });
    });
}
