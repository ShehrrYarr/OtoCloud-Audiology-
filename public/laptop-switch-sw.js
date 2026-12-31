/*
 * Runs only on the computer with OtoCloud for working offline (resources/js/ux/laptop-switch.js).
 * When a page of the website can't be opened because there is no internet, it shows a small page
 * that moves on to OtoCloud on this computer. It stores nothing and changes no other request.
 */
const link = new URL(self.location.href).searchParams.get('link') || '';

const escape = (text) => text.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

function noInternet(wanted) {
    const to = /^https?:\/\//.test(link) ? escape(link) : '';
    return new Response(`<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>No internet · OtoCloud</title>
${to ? `<meta http-equiv="refresh" content="3;url=${to}">` : ''}
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;background:#f6f7f5;color:#12312c}
main{max-width:26rem;padding:2rem;text-align:center}h1{font-size:1.4rem;margin:0 0 .5rem}p{margin:0 0 1.5rem}
a{display:inline-block;margin:.25rem;padding:.6rem 1.1rem;border-radius:.5rem;font-weight:600;text-decoration:none;color:#0f4c44;border:1px solid #0f4c44}
a.main{background:#0f4c44;color:#fff}</style></head>
<body><main><h1>No internet</h1><p>OtoCloud on this laptop opens now. Sign in there with your PIN.</p>
${to ? `<a class="main" href="${to}">Open now</a>` : ''}<a href="${escape(wanted)}">Try the website again</a></main></body></html>`,
    { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
}

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.mode !== 'navigate' || request.method !== 'GET') return;
    event.respondWith(fetch(request).catch(() => noInternet(request.url)));
});
