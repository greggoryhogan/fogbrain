self.addEventListener('message', event => {
    if (event.data === 'fogbrain:ready' && event.ports[0]) event.ports[0].postMessage(true);
});

self.addEventListener('push', event => {
    let message;
    try { message = event.data.json(); } catch (_) { return; }
    if (!message.fogbrain) return;
    event.waitUntil(self.registration.showNotification(message.title, {
        body: message.body,
        data: { fogbrain: true, url: message.url }
    }));
});

self.addEventListener('notificationclick', event => {
    const data = event.notification.data;
    if (!data || !data.fogbrain) return;
    event.notification.close();
    const url = new URL(data.url, self.location.origin);
    if (url.origin !== self.location.origin) return;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window' });
        const existing = windows.find(client => client.url === url.href);
        if (existing) return existing.focus();
        return self.clients.openWindow(url.href);
    })());
});
