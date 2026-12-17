// This scope covers only the public, data-free workspace. Never cache session or API responses.
// The shared favicon loads normally and never joins the offline workspace cache.
const version = 'lotvia-offline-v3';
const files = ['index.html', 'work.css', 'work.js', 'vault.js'].map(file => new URL(file, self.registration.scope).href);
self.addEventListener('install', event => event.waitUntil((async () => {
    const cache = await caches.open(version);
    await cache.addAll(files.map(url => new Request(url, {cache: 'reload', credentials: 'omit'})));
})()));
self.addEventListener('activate', event => event.waitUntil((async () => {
    for (const name of await caches.keys()) {
        if (name.startsWith('lotvia-offline-') && name !== version) await caches.delete(name);
    }
    await self.clients.claim();
})()));
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    url.search = '';
    if (event.request.method !== 'GET' || !files.includes(url.href)) return;
    event.respondWith(caches.open(version).then(async cache => (await cache.match(url.href)) || fetch(event.request)));
});
