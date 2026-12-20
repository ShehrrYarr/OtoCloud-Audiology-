/**
 * Links marked `data-download` (PDF reports) are fetched in the background so
 * the clicked link can show a spinner until the file arrives. Anything that
 * isn't the file (e.g. "PDF service unavailable") opens as a normal page.
 */
import { track, releaseAll } from './busy';

function filenameFrom(response, fallback) {
    const header = response.headers.get('Content-Disposition') ?? '';
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(header);
    return match ? decodeURIComponent(match[1]) : fallback;
}

async function download(link) {
    const href = link.href;
    track(link, 'download');
    try {
        const response = await fetch(href, { credentials: 'same-origin', headers: { Accept: 'application/pdf' } });
        const type = response.headers.get('Content-Type') ?? '';
        if (!response.ok || !/pdf|octet-stream/i.test(type)) {
            window.location.href = href;
            return;
        }
        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        const a = Object.assign(document.createElement('a'), { href: url, download: filenameFrom(response, 'report.pdf') });
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    } catch {
        window.location.href = href; // offline or blocked: let the browser show what happened
    } finally {
        releaseAll('download');
    }
}

export function initDownloads() {
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[data-download][href]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        if (!link.classList.contains('oto-busy')) download(link);
    });
}
