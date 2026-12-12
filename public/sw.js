/*
 * AgendaJá — service worker: notificações no telemóvel (Web Push), app instalável
 * e cópias guardadas para quem tem rede fraca ou dados caros:
 * - estilos, scripts, letra e ícones: guardados uma vez e servidos do telemóvel;
 * - fotos: guardadas depois de vistas (as últimas 120);
 * - páginas marcadas pelo servidor (cabeçalho X-Offline: Explorar, Trabalhos, página do negócio,
 *   as minhas marcações): vão sempre à rede; sem rede, mostra-se a última cópia ou «Sem internet».
 * Ao sair da conta, as páginas guardadas apagam-se.
 */

const VERSION = 'v1';
const STATIC = 'static-' + VERSION;
const IMAGES = 'images-' + VERSION;
const PAGES = 'pages-' + VERSION;
const OFFLINE = '/offline';
const MAX_IMAGES = 120;
const MAX_PAGES = 30;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC).then((c) => c.addAll([OFFLINE, '/icons/icon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keep = [STATIC, IMAGES, PAGES];
        for (const key of await caches.keys()) {
            if (!keep.includes(key)) await caches.delete(key);
        }
        await self.clients.claim();
    })());
});

async function trim(cacheName, max) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    for (let i = 0; i < keys.length - max; i++) await cache.delete(keys[i]);
}

async function cacheFirst(request, cacheName, max) {
    const cached = await caches.match(request);
    if (cached) return cached;

    const response = await fetch(request);
    if (response.ok && response.type === 'basic') {
        const cache = await caches.open(cacheName);
        await cache.put(request, response.clone());
        if (max) trim(cacheName, max);
    }
    return response;
}

async function page(request) {
    try {
        const response = await fetch(request);
        if (response.ok && response.headers.get('X-Offline') === '1') {
            const cache = await caches.open(PAGES);
            await cache.put(request, response.clone());
            trim(PAGES, MAX_PAGES);
        }
        return response;
    } catch (e) {
        return (await caches.match(request, { cacheName: PAGES })) || (await caches.match(OFFLINE)) || Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (url.origin !== self.location.origin) return;

    // Saiu da conta: apaga as páginas guardadas (podem ter dados da pessoa).
    if (request.method === 'POST' && url.pathname === '/logout') {
        event.waitUntil(caches.delete(PAGES));
        return;
    }

    if (request.method !== 'GET') return;

    if (request.mode === 'navigate') {
        event.respondWith(page(request));
        return;
    }

    // Ficheiros com versão no nome ou no endereço: não mudam, podem vir do telemóvel.
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')
        || /^\/(livewire[^/]*\/livewire|flux\/flux)[^/]*\.js$/.test(url.pathname)) {
        event.respondWith(cacheFirst(request, STATIC));
        return;
    }

    // Fotos (cada foto nova tem um nome novo).
    if (url.pathname.startsWith('/storage/') && /\.(webp|jpe?g|png)$/i.test(url.pathname)) {
        event.respondWith(cacheFirst(request, IMAGES, MAX_IMAGES));
    }
});

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { title: 'AgendaJá', body: event.data ? event.data.text() : '' };
    }

    const title = data.title || 'AgendaJá';

    event.waitUntil(self.registration.showNotification(title, {
        body: data.body || '',
        icon: data.icon || '/icons/icon-192.png',
        badge: data.badge || '/icons/badge-96.png',
        tag: data.tag,
        renotify: Boolean(data.tag),
        data: data.data || {},
        vibrate: [80, 40, 80],
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/';

    event.waitUntil((async () => {
        const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of all) {
            if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                await client.focus();
                return client.navigate(url);
            }
        }

        return self.clients.openWindow(url);
    })());
});
