/* Service worker: chỉ dùng để nhận thông báo đẩy (không lưu cache trang). */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: event.data ? event.data.text() : '' };
    }

    event.waitUntil(
        (async () => {
            // Báo cho các trang đang mở để chuông cập nhật ngay
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            windows.forEach((c) => c.postMessage({ type: 'notification' }));

            await self.registration.showNotification(data.title || 'Thông báo mới', {
                body: data.body || '',
                tag: data.tag || undefined,
                data: { url: data.url || '/' },
                lang: 'vi',
            });
        })(),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/', self.location.origin).href;

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            for (const c of windows) {
                if (new URL(c.url).origin !== self.location.origin) continue;
                await c.focus();
                try {
                    await c.navigate(url);
                } catch {
                    // Trang chưa do service worker này quản lý: mở cửa sổ mới
                    await self.clients.openWindow(url);
                }
                return;
            }
            await self.clients.openWindow(url);
        })(),
    );
});
