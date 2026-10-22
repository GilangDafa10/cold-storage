const ASSETS = __PDA_ASSETS__;
const CACHE = 'kent-pda-__PDA_VERSION__';
self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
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
        if (response.ok) { const copy = response.clone(); event.waitUntil(caches.open(CACHE).then(cache => cache.put(url.href, copy))); }
        return response;
    }).catch(() => caches.match(url.href)));
});
