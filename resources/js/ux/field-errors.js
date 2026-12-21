/**
 * Screen-reader wiring for validation errors (WCAG 1.3.1, 3.3.1): every field Bootstrap
 * marks .is-invalid gets aria-invalid and is described by its .invalid-feedback message.
 * Works for any form, because it follows the DOM rather than each component.
 */
let seq = 0;
let queued = false;

function feedbackFor(field) {
    const group = field.closest('.input-group, .form-floating, .form-check') ?? field.parentElement;
    return group?.querySelector(':scope > .invalid-feedback') ?? group?.parentElement?.querySelector(':scope > .invalid-feedback') ?? null;
}

// Date pickers live in wire:ignore, so their error shows as a sibling message instead of a class.
function pickerError(field) {
    const picker = field.closest('.oto-date-picker');
    if (! picker) return null;
    let next = picker.nextElementSibling;
    while (next && ! next.matches('.invalid-feedback')) next = next.nextElementSibling;
    return next;
}

function sync() {
    queued = false;
    document.querySelectorAll('input, select, textarea').forEach((field) => {
        const picker = pickerError(field);
        const invalid = field.classList.contains('is-invalid') || !! picker;
        const owned = field.dataset.errorLink;

        if (! invalid) {
            if (field.getAttribute('aria-invalid') === 'true') field.removeAttribute('aria-invalid');
            if (owned) {
                const ids = (field.getAttribute('aria-describedby') ?? '').split(' ').filter((id) => id && id !== owned);
                ids.length ? field.setAttribute('aria-describedby', ids.join(' ')) : field.removeAttribute('aria-describedby');
                delete field.dataset.errorLink;
            }
            return;
        }

        field.setAttribute('aria-invalid', 'true');
        const message = picker ?? feedbackFor(field);
        if (! message) return;
        message.id ||= `field-error-${++seq}`;
        const ids = (field.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean);
        if (! ids.includes(message.id)) field.setAttribute('aria-describedby', [...ids, message.id].join(' '));
        field.dataset.errorLink = message.id;
    });
}

function queue() {
    if (queued) return;
    queued = true;
    requestAnimationFrame(sync);
}

export function initFieldErrors() {
    new MutationObserver(queue).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class'] });
    document.addEventListener('livewire:navigated', queue);
    queue();
}
