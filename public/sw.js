/*
 * MailBosun service worker: makes the screen installable as an app, shows a
 * small offline page when there is no connection, and shows push notifications
 * for new alerts (even when the app is closed), opening Alerts when tapped.
 * Pages always come from the network: security data must never be stale.
 */
const CACHE = 'mailbosun-offline-v1';
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll([OFFLINE_URL, '/images/mailbosun-mark.svg'])));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE_URL)));
    }
});

self.addEventListener('push', (event) => {
    let message = {};
    try { message = event.data ? event.data.json() : {}; } catch (e) { message = { title: event.data ? event.data.text() : '' }; }
    const title = message.title || 'MailBosun';
    const options = Object.assign({}, message, { data: Object.assign({ url: '/alerts' }, message.data || {}) });
    delete options.title;
    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/alerts';
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (new URL(client.url).origin === self.location.origin) {
                await client.focus();
                return client.navigate(url);
            }
        }
        return self.clients.openWindow(url);
    })());
});
