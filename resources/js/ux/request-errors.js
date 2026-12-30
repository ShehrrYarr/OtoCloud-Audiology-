/**
 * Friendly handling when a Livewire action fails, instead of Livewire's raw error modal
 * (kept while APP_DEBUG is on, where the stack trace helps):
 *  - 419 session expired: offer to reload
 *  - 429 too many requests, 403/404 (lost access / record gone), 5xx: an explanatory toast,
 *    with the error reference from the server page so support can find the log entry.
 * Network failures (no response) are left to connection.js and its offline banner.
 */
import { onLivewire } from './livewire-hooks';

let expiredPromptOpen = false;

function toast(message, type = 'danger') {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message, type } }));
}

function referenceFrom(content) {
    return /data-error-ref="([A-Za-z0-9-]+)"/.exec(content ?? '')?.[1] ?? null;
}

async function sessionExpired() {
    if (expiredPromptOpen) return;
    expiredPromptOpen = true;
    const reload = await (window.otoConfirm ?? ((t, x) => Promise.resolve(window.confirm(`${t}\n\n${x}`))))(
        'Your session expired',
        'For your security, this page needs a reload before it can save. Changes you made since your last save on this page may need to be entered again.',
        'Reload the page',
        'info',
    );
    expiredPromptOpen = false;
    if (reload) window.location.reload();
}

export function initRequestErrors() {
    if (document.documentElement.hasAttribute('data-app-debug')) return;

    onLivewire((Livewire) => {
        Livewire.hook('request', ({ fail }) => {
            fail(({ status, content, preventDefault }) => {
                if (content === null || status === 0) return; // offline: connection.js handles it

                if (status === 419) {
                    preventDefault();
                    sessionExpired();
                    return;
                }

                preventDefault();
                if (status === 429) {
                    toast('Too many requests in a short time. Wait a moment, then try again.', 'warning');
                } else if (status === 423) {
                    toast('This laptop had no internet for 30 days, so nothing new can be saved. Connect it to the internet once.', 'warning');
                } else if (status === 403) {
                    toast('You no longer have access to do that. Reload the page; you may need to sign in again.');
                } else if (status === 404) {
                    toast('That record no longer exists; someone may have deleted it. Reload the page to see the latest.', 'warning');
                } else {
                    const ref = referenceFrom(content);
                    toast(`Something went wrong and your last change wasn't saved. Please try again.${ref ? ` Reference: ${ref}` : ''}`);
                }
            });
        });
    });
}
