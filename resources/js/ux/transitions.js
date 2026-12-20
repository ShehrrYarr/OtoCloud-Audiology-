/**
 * Page transitions for wire:navigate: the old page content dims while the next
 * one loads, then the new content fades in while rising ~8px (~200ms). Only the
 * element marked `data-page-content` moves; the top bar and sidebar stay still.
 * Reduced-motion users get no movement (see app.css).
 */
const LEAVING = 'oto-page-leaving';
const ENTERING = 'oto-page-enter';

const content = () => document.querySelector('[data-page-content]');

export function initTransitions() {
    document.addEventListener('livewire:navigate', (event) => {
        // A plain history restore swaps instantly; only dim for real loads.
        if (event.detail?.cached) return;
        // Other listeners (e.g. the designer's "unsaved changes" prompt) may cancel the visit:
        // look once they have all run.
        queueMicrotask(() => !event.defaultPrevented && content()?.classList.add(LEAVING));
    });

    document.addEventListener('livewire:navigated', () => {
        const el = content();
        if (!el || !window.__otoNavigatedOnce) {
            window.__otoNavigatedOnce = true; // first page load: no animation
            return;
        }
        el.classList.remove(LEAVING);
        el.classList.add(ENTERING);
        el.addEventListener('animationend', () => el.classList.remove(ENTERING), { once: true });
    });
}
