import { computed, reactive } from 'vue';
import { usePage } from '@inertiajs/vue3';

/*
 * Cài app lên màn hình chính (PWA).
 * Mọi trang có prop `pwa` = app gắn với trang: app chính, hoặc app riêng của module (vd. Chấm công).
 * Đổi trang thì đổi manifest + biểu tượng iPhone theo, nên "Cài app" ở trang Chấm công là cài app Chấm công.
 * Chrome/Edge có lời mời cài (beforeinstallprompt) thì bấm là cài; máy khác (iPhone...) hiện hướng dẫn.
 */
const state = reactive({ app: null, standalone: false, tick: 0, helpOpen: false, opened: null });
// manifest -> lời mời cài của trình duyệt (để ngoài reactive: prompt() cần đúng đối tượng gốc)
const prompts = new Map();
let started = false;
let ownApps = []; // app riêng người dùng được dùng (prop chung `pwaApps`)

const manifestHref = () => document.querySelector('link[rel="manifest"]')?.getAttribute('href') ?? '';

function setHead(selector, tag, attrs, key, value) {
    let el = document.head.querySelector(selector);
    if (!el) {
        el = document.createElement(tag);
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        document.head.appendChild(el);
    }
    if (el.getAttribute(key) !== value) el.setAttribute(key, value);
}

/** Gọi một lần khi tải app (trước khi trình duyệt kịp gửi lời mời cài). */
export function startInstallApp() {
    if (started || typeof window === 'undefined') return;
    started = true;

    const mq = window.matchMedia?.('(display-mode: standalone)');
    state.standalone = !!(mq?.matches || window.navigator.standalone);
    mq?.addEventListener?.('change', (e) => (state.standalone = e.matches));

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault(); // không hiện thanh gợi ý của Chrome, dùng nút "Cài app" của mình
        prompts.set(manifestHref(), e);
        state.tick++;
    });
    window.addEventListener('appinstalled', () => {
        prompts.delete(manifestHref());
        state.tick++;
    });

    // Mở từ biểu tượng app riêng (đường dẫn có ?pwa=): nhớ trong cửa sổ app để đăng nhập lại vẫn về đúng app
    const key = new URLSearchParams(window.location.search).get('pwa');
    if (key && state.standalone) saveOpened(key);
    state.opened = openedAppKey();
}

function saveOpened(key) {
    state.opened = key;
    try {
        sessionStorage.setItem('pwa-app', key);
    } catch {
        /* trình duyệt chặn lưu trữ */
    }
}

/** App đang mở trong cửa sổ này: 'main', khóa app riêng (vd. 'attendance'), hoặc null (trình duyệt / chưa biết). */
export function openedAppKey() {
    try {
        return sessionStorage.getItem('pwa-app');
    } catch {
        return state.opened;
    }
}

/** Phạm vi của app đang mở: '/' hoặc phần riêng của app (vd. '/attendance', chỉ Android). */
export const openedAppScope = () => ownApps.find((a) => a.key === openedAppKey())?.scope ?? '/';

/**
 * Gọi mỗi lần đổi trang. Chỉ khi đang chạy dạng app (standalone): đường dẫn có ?pwa= thì nhớ app đó.
 * Lúc vừa mở app từ màn hình chính (trang đầu, không có trang trước) mà đã đăng nhập và chưa nhớ gì
 * thì nhớ app của trang mở đầu: app riêng cài trên iPhone từ trang không có ?pwa= vẫn nhận ra;
 * app chính mở ở "/" thì nhớ 'main', sau đó tải lại ở trang Chấm công cũng không bị đổi.
 */
export function rememberApp(page, initial = false) {
    ownApps = page?.props?.pwaApps ?? ownApps;
    if (!state.standalone || !page) return;
    const key = new URLSearchParams((page.url ?? '').split('?')[1] ?? '').get('pwa');
    if (key) saveOpened(key);
    else if (initial && !document.referrer && !openedAppKey() && page.props?.auth?.user && page.props?.pwa?.key) {
        saveOpened(page.props.pwa.key);
    }
}

/** Tên route khớp mẫu kiểu Laravel `Str::is` (vd. 'attendance.*'). */
export function routeMatches(name, pattern) {
    if (!name || !pattern) return false;
    const esc = (part) => part.replace(/[.+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp('^' + pattern.split('*').map(esc).join('.*') + '$').test(name);
}

/**
 * Đang mở trong app riêng (vd. app Chấm công): `scope` = { key, name, home, match } của app đó, ngược lại null.
 * Khi đó giao diện chỉ còn các trang của app (menu, nút tắt, chuông), trang khác tự quay về `home`.
 */
export function useAppMode() {
    const page = usePage();
    const scope = computed(() => {
        const key = state.opened;
        if (!key || key === 'main') return null;
        return (page.props.pwaApps ?? []).find((a) => a.key === key) ?? null;
    });
    const inScope = (routeName) => !!scope.value && routeMatches(routeName, scope.value.match);
    return { scope, inScope };
}

/** Gắn manifest, biểu tượng, tên app của trang hiện tại vào <head>. */
export function applyPwa(pwa) {
    if (!pwa || typeof document === 'undefined') return;
    state.app = pwa;
    setHead('link[rel="manifest"]', 'link', { rel: 'manifest' }, 'href', pwa.manifest);
    if (pwa.icon) setHead('link[rel="apple-touch-icon"]', 'link', { rel: 'apple-touch-icon' }, 'href', pwa.icon);
    setHead('meta[name="apple-mobile-web-app-title"]', 'meta', { name: 'apple-mobile-web-app-title' }, 'content', pwa.name);
}

function platform() {
    if (typeof window === 'undefined') return 'desktop';
    if (!window.isSecureContext) return 'insecure';
    const ua = navigator.userAgent;
    if (/iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'ios';
    if (/android/i.test(ua)) return 'android';
    return 'desktop';
}

export function useInstallApp() {
    const app = computed(() => state.app);
    const standalone = computed(() => state.standalone);
    // Trình duyệt đã sẵn lời mời cài cho app của trang này
    const canPrompt = computed(() => state.tick >= 0 && !!state.app && prompts.has(state.app.manifest));

    async function install() {
        const href = manifestHref();
        const e = prompts.get(href);
        if (!e) {
            state.helpOpen = true;
            return false;
        }
        prompts.delete(href); // mỗi lời mời chỉ dùng được một lần
        state.tick++;
        e.prompt();
        const choice = await e.userChoice.catch(() => null);
        return choice?.outcome === 'accepted';
    }

    return {
        app,
        standalone,
        canPrompt,
        install,
        helpOpen: computed({ get: () => state.helpOpen, set: (v) => (state.helpOpen = v) }),
        platform: platform(),
    };
}
