/**
 * Đăng ký service worker (public/sw.js), dùng chung cho thông báo đẩy và bộ nhớ đệm.
 * Mã cache nằm trong địa chỉ: đổi mã thì trình duyệt cài bản mới và xóa phần cũ, đăng ký thông báo đẩy vẫn giữ.
 */
let version = null;

export const swSupported = () => window.isSecureContext && 'serviceWorker' in navigator;

/** null = không lưu đệm. */
export function setCacheVersion(v) {
    version = v;
}

const swUrl = () => (version ? `/sw.js?cache=${encodeURIComponent(version)}` : '/sw.js');

const newest = (reg) => reg.installing ?? reg.waiting ?? reg.active;

export const registerWorker = () => navigator.serviceWorker.register(swUrl(), { scope: '/' });

/** Bản đang (hoặc sắp) chạy có đúng địa chỉ hiện tại không. */
export const isCurrentWorker = (reg) => newest(reg)?.scriptURL === new URL(swUrl(), window.location.origin).href;

/** Chờ service worker vừa đăng ký chạy xong bước khởi động; null = bị bản khác thay. */
export function whenActive(reg) {
    const worker = newest(reg);
    if (!worker || worker.state === 'activated') return Promise.resolve(worker);
    return new Promise((resolve) => {
        worker.addEventListener('statechange', () => {
            if (worker.state === 'activated') resolve(worker);
            if (worker.state === 'redundant') resolve(null);
        });
    });
}
