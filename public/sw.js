/*
 * Service worker: nhận thông báo đẩy, và giữ sẵn phần nặng của app khi bật Bộ nhớ đệm.
 * Đăng ký qua resources/js/utils/serviceWorker.js: "/sw.js" = không lưu gì; "/sw.js?cache=<mã>" = có lưu.
 * Đổi mã (bật lại, "Xóa cache mọi máy") hoặc tắt thì phần cũ đã lưu bị xóa khi service worker mới chạy.
 * CHỈ lưu tệp tĩnh. Trang và số liệu (tiền, tồn kho, hóa đơn) luôn đi thẳng tới máy chủ.
 */
const PREFIX = 'pos-static-';
const VERSION = new URL(self.location.href).searchParams.get('cache');
const CACHE = VERSION ? PREFIX + VERSION : null;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) =>
    event.waitUntil(
        (async () => {
            const names = await caches.keys();
            await Promise.all(names.filter((n) => n.startsWith(PREFIX) && n !== CACHE).map((n) => caches.delete(n)));
            await self.clients.claim();
        })(),
    ),
);

if (CACHE) {
    // Tệp build có mã băm trong tên, ảnh tải lên có tên ngẫu nhiên, biểu tượng app có ?v=: đổi nội dung là đổi địa chỉ
    const STATIC = /^\/(build\/assets\/|avatars\/|uploads\/(avatars|branding)\/|apps\/[^/]+\/icon-)/;
    const keep = (res) => res.ok && res.type === 'basic' && !(res.headers.get('Content-Type') || '').includes('text/html');

    const cacheFirst = async (request) => {
        let cache = null;
        try {
            cache = await caches.open(CACHE);
            const hit = await cache.match(request, { ignoreVary: true });
            if (hit) return hit;
        } catch {
            // trình duyệt chặn / đầy bộ nhớ: tải như bình thường
        }
        const res = await fetch(request);
        if (cache && keep(res)) cache.put(request, res.clone()).catch(() => {});
        return res;
    };

    self.addEventListener('fetch', (event) => {
        const { request } = event;
        const url = new URL(request.url);
        if (request.method !== 'GET' || url.origin !== self.location.origin || !STATIC.test(url.pathname)) return;
        event.respondWith(cacheFirst(request));
    });

    // Tải sẵn mọi tệp của bản build hiện tại, bỏ tệp của bản build cũ
    const precache = async () => {
        const res = await fetch('/build/manifest.json', { cache: 'no-cache' });
        if (!res.ok) return false;
        const files = new Set();
        for (const entry of Object.values(await res.json())) {
            [entry.file, ...(entry.css || []), ...(entry.assets || [])].forEach((f) => {
                if (/\.(js|css|woff2)$/.test(f)) files.add(`/build/${f}`);
            });
        }

        const cache = await caches.open(CACHE);
        const have = new Set();
        for (const request of await cache.keys()) {
            const path = new URL(request.url).pathname;
            if (path.startsWith('/build/') && /\.(js|css|woff2)$/.test(path) && !files.has(path)) await cache.delete(request);
            else have.add(path);
        }

        const missing = [...files].filter((f) => !have.has(f));
        while (missing.length) {
            await Promise.all(
                missing.splice(0, 6).map(async (f) => {
                    const r = await fetch(f);
                    if (keep(r)) await cache.put(f, r);
                }),
            );
        }
        return true;
    };

    self.addEventListener('message', (event) => {
        if (event.data?.type !== 'precache') return;
        event.waitUntil(
            precache()
                .catch(() => false)
                .then((ok) => event.ports[0]?.postMessage({ ok })),
        );
    });
}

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
                icon: data.icon || undefined, // biểu tượng app đã cài trên máy này
                badge: data.badge || undefined, // hình nhỏ một màu trên thanh trạng thái Android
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
            // App riêng (phạm vi hẹp, vd. /attendance) chỉ dùng lại cửa sổ của nó, không chiếm cửa sổ app chính
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            for (const c of windows) {
                if (!c.url.startsWith(self.registration.scope)) continue;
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
