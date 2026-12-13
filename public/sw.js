/* VietFeed service worker.
 * - Pages: always network first. Article pages the reader opened are kept
 *   (last 20) so they can be reread offline; anything else falls back to
 *   /offline. Nothing else is cached, and logout clears the page cache.
 * - /build assets are content-hashed: cache first.
 * - Same-origin GET only. API, billing, admin, auth and cross-origin
 *   requests are never touched.
 */
const VERSION = 'v2';
const SHELL = `vf-shell-${VERSION}`;
const PAGES = 'vf-pages';
const ASSETS = 'vf-assets';
const RECENT = '/__vf-recent.json';
const MAX_PAGES = 20;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(SHELL).then((c) => c.addAll(['/offline', '/icons/icon-192.png'])));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keep = [SHELL, PAGES, ASSETS];
        for (const key of await caches.keys()) if (!keep.includes(key)) await caches.delete(key);
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    if (event.data === 'vf:clear-pages') event.waitUntil(caches.delete(PAGES));
});

const SKIP = /^\/(api|admin|billing|stripe|login|logout|register|password|email|auth|verify|onboarding|ho-so|profile)\b/;

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin || SKIP.test(url.pathname)) return;

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(cacheFirst(req));
        return;
    }
    if (req.mode === 'navigate') event.respondWith(page(event, url));
});

async function cacheFirst(req) {
    const cache = await caches.open(ASSETS);
    const hit = await cache.match(req);
    if (hit) return hit;
    const res = await fetch(req);
    if (res.ok) {
        await cache.put(req, res.clone());
        const keys = await cache.keys();
        for (const old of keys.slice(0, Math.max(0, keys.length - 60))) await cache.delete(old);
    }
    return res;
}

async function page(event, url) {
    try {
        const res = await fetch(event.request);
        if (res.ok && url.pathname.startsWith('/articles/') && !res.redirected) {
            event.waitUntil(remember(url, res.clone()));
        }
        return res;
    } catch (err) {
        const cache = await caches.open(PAGES);
        const hit = await cache.match(url.pathname);
        if (hit) {
            // Tell the page it is a saved copy so it can say so.
            const html = (await hit.text()).replace(/<html\b/i, '<html data-vf-cached="1"');
            return new Response(html, { headers: hit.headers });
        }
        return (await caches.match('/offline')) || Response.error();
    }
}

async function remember(url, res) {
    const cache = await caches.open(PAGES);
    const html = await res.clone().text();
    const m = html.match(/<title>([\s\S]*?)<\/title>/i);
    const title = (m ? m[1] : url.pathname).replace(/\s+[—-]\s+VietFeed\s*$/, '').trim();
    await cache.put(url.pathname, new Response(html, { headers: res.headers }));

    const old = await cache.match(RECENT);
    let list = old ? await old.json().catch(() => []) : [];
    list = [{ url: url.pathname, title, at: Date.now() }, ...list.filter((x) => x.url !== url.pathname)];
    for (const gone of list.slice(MAX_PAGES)) await cache.delete(gone.url);
    list = list.slice(0, MAX_PAGES);
    await cache.put(RECENT, new Response(JSON.stringify(list), { headers: { 'Content-Type': 'application/json' } }));
}
