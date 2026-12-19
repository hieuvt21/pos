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

/** App riêng trên Android đăng ký thêm service worker theo phạm vi của nó (vd. '/attendance'), xem useNotifications. */
export const registerWorker = (scope = '/') => navigator.serviceWorker.register(swUrl(), { scope });

/** Bản đăng ký đúng phạm vi này (getRegistration trả cả bản rộng hơn nên phải so lại); không có thì null. */
export async function workerAt(scope = '/') {
    const reg = await navigator.serviceWorker.getRegistration(scope);
    return reg && new URL(reg.scope).pathname === scope ? reg : null;
}

/** Mọi phạm vi đã đăng ký trên máy này. */
export const allWorkers = () => navigator.serviceWorker.getRegistrations();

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
