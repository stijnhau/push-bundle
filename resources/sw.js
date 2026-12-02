// Service worker for browser (Web Push) notifications, from stijnhau/push-bundle. Served at the site
// root (config/routes_service_worker.php) so its scope is the whole site. The payload is a
// Stijnhau\PushBundle\PushMessage: {title, body, url, tag}.
const DEFAULT_TITLE = __DEFAULT_TITLE__;

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(self.registration.showNotification(data.title || DEFAULT_TITLE, {
        body: data.body || '',
        tag: data.tag || undefined,
        data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Only ever open pages of this site.
    let url = new URL(event.notification.data?.url || '/', self.location.origin);
    if (url.origin !== self.location.origin) {
        url = new URL('/', self.location.origin);
    }

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        // The page itself if it's open, else any tab of the site, rather than yet another tab.
        const exact = windows.find((client) => client.url === url.href);
        if (exact) {
            return exact.focus();
        }
        const tab = windows.find((client) => new URL(client.url).origin === url.origin);
        if (tab) {
            await tab.focus();
            return tab.navigate(url.href);
        }

        return self.clients.openWindow(url.href);
    })());
});
