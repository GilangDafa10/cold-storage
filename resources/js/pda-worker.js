const ASSETS = __PDA_ASSETS__;
const CACHE = 'kent-pda-__PDA_VERSION__';
const SHELL = ASSETS[0];
const isShell = url => ['/cold-storage/forklift', '/cold-storage/pda/workspace'].includes(new URL(url).pathname);
function canCache(url, response) {
    return response.ok && !response.redirected
        && (!isShell(url) || response.headers.get('X-PDA-Shell') === 'forklift');
}
self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(async cache => {
        await cache.addAll(ASSETS.slice(1));
        const response = await fetch(SHELL);
        if (canCache(SHELL, response)) {
            await cache.put(SHELL, response);
        } else {
            // Keep a trusted offline shell when an update happens after logout.
            const previous = await caches.match(SHELL);
            if (previous && canCache(SHELL, previous)) await cache.put(SHELL, previous);
        }
    }).then(() => self.skipWaiting()));
});
self.addEventListener('activate', event => {
    event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('kent-pda-') && key !== CACHE).map(key => caches.delete(key)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET') return;
    const url = new URL(event.request.url);
    // Pane fragments identify the same generic shell, including offline reloads.
    url.hash = '';
    // Only the PDA shell and its versioned assets. Never cache API, login or admin responses.
    if (!ASSETS.includes(url.href)) return;
    event.respondWith(fetch(event.request).then(response => {
        if (canCache(url.href, response)) { const copy = response.clone(); event.waitUntil(caches.open(CACHE).then(cache => cache.put(url.href, copy))); }
        return response;
    }).catch(async error => {
        const cached = await caches.match(url.href);
        if (cached && canCache(url.href, cached)) return cached;
        throw error;
    }));
});
