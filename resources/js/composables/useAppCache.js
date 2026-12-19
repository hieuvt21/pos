import { computed, reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { allWorkers, isCurrentWorker, registerWorker, setCacheVersion, swSupported, whenActive, workerAt } from '@/utils/serviceWorker';

/**
 * Bộ nhớ đệm trên máy này (bật / tắt ở Hệ thống → Cài đặt app, prop chung `appCache`).
 * - Service worker giữ sẵn JS, CSS, font, biểu tượng (không giữ trang hay số liệu).
 * - Menu tải trước trang khi rê chuột / chạm; bản tải trước chỉ dùng trong PREFETCH_FOR rồi bỏ.
 */
const PREFIX = 'pos-static-';
const DONE_KEY = 'pos.cacheReady'; // bản build đã tải sẵn trên máy này
export const PREFETCH_FOR = '5s';

const state = reactive({ files: null });
let applied = null;

const ourCaches = async () => (await caches.keys()).filter((k) => k.startsWith(PREFIX));

async function countFiles() {
    try {
        let n = 0;
        for (const name of await ourCaches()) n += (await (await caches.open(name)).keys()).length;
        state.files = n;
    } catch {
        state.files = null;
    }
}

async function dropCaches() {
    try {
        localStorage.removeItem(DONE_KEY);
        await Promise.all((await ourCaches()).map((k) => caches.delete(k)));
    } catch {
        // trình duyệt chặn lưu trữ: không có gì để xóa
    }
}

// Tải sẵn cả bản build lúc máy rảnh, mỗi bản build một lần
async function precache(build) {
    if (navigator.connection?.saveData) return;
    try {
        if (localStorage.getItem(DONE_KEY) === build) return;
        const reg = await workerAt('/');
        const worker = reg && (await whenActive(reg));
        if (!worker) return;
        const channel = new MessageChannel();
        channel.port1.onmessage = (e) => {
            if (e.data?.ok) localStorage.setItem(DONE_KEY, build);
            countFiles();
        };
        worker.postMessage({ type: 'precache' }, [channel.port2]);
    } catch {
        // lần mở sau thử lại
    }
}

/** Gọi khi tải app và sau mỗi lần đổi trang (app.js): làm theo công tắc, mã cache mới thì cài lại. */
export async function applyAppCache(page) {
    const config = page?.props?.appCache;
    if (!config || !swSupported()) return;
    const version = config.enabled ? config.version : null;
    const build = `${version}|${page.version}`;
    if (build === applied) return;
    applied = build;

    setCacheVersion(version);
    try {
        // Bản đã đăng ký (cả bản riêng của app Chấm công) mà khác mã thì cài lại; giữ service worker để vẫn nhận thông báo đẩy
        for (const reg of await allWorkers()) {
            if (!isCurrentWorker(reg)) await registerWorker(new URL(reg.scope).pathname);
        }
        if (version) {
            if (!(await workerAt('/'))) await registerWorker();
            if ('requestIdleCallback' in window) requestIdleCallback(() => precache(build), { timeout: 5000 });
            else setTimeout(() => precache(build), 2000);
        } else {
            await dropCaches();
            countFiles();
        }
    } catch {
        applied = null; // mất mạng: lần đổi trang sau thử lại
    }
}

/** Xóa phần đã lưu trên máy này rồi tải lại app. */
async function clearDevice() {
    router.flushAll();
    await dropCaches();
    window.location.reload();
}

export function useAppCache() {
    const page = usePage();
    const enabled = computed(() => !!page.props.appCache?.enabled);

    /** Chạm vào mục menu trên điện thoại: tải trước ngay khi ngón tay chạm xuống. */
    const prefetchOnTouch = (href) => {
        if (enabled.value) router.prefetch(href, {}, { cacheFor: PREFETCH_FOR });
    };

    return {
        enabled,
        supported: swSupported(),
        state,
        countFiles,
        clearDevice,
        prefetchOnTouch,
        prefetch: computed(() => (enabled.value ? 'hover' : false)),
    };
}
