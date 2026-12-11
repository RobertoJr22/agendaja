/* AgendaJá — service worker: notificações no telemóvel (Web Push) e app instalável. */

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// Necessário para o navegador oferecer «Instalar app» (não guarda páginas em cache).
self.addEventListener('fetch', () => {});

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
