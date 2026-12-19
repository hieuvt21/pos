import { reactive } from 'vue';
import { openedAppKey, openedAppScope } from '@/composables/useInstallApp';
import { registerWorker, whenActive, workerAt } from '@/utils/serviceWorker';
import { xsrfFetch } from '@/utils/xsrfFetch';

/**
 * Thông báo trong app (chuông trên thanh trên) + thông báo đẩy về máy.
 * Trạng thái dùng chung cho cả app (chuông trên thanh trên, Cài đặt → Thông báo).
 * Hỏi server khoảng 30 giây một lần khi trang đang mở; trang ẩn thì ngừng, mở lại thì hỏi ngay.
 */
const POLL_MS = 30000;
const FEED_TIMEOUT = 15000; // mạng treo thì bỏ, báo lỗi để bấm thử lại

const state = reactive({
    items: [],
    unread: 0,
    loaded: false,
    failed: false, // lần hỏi gần nhất bị lỗi
    fresh: [], // thông báo mới đến kể từ lần hỏi trước (để hiện toast)
    push: 'checking', // checking | unsupported | insecure | ios-install | denied | off | on | busy
    pushError: '',
    pushEnabled: true, // công tắc chung của cửa hàng (Cài đặt → Thông báo → App)
});

let users = 0;
let timer = null;
let lastFetch = 0;
let maxId = 0;
let inflight = null;
let listening = false;

// Mở trong app riêng (vd. app Chấm công): server chỉ trả các loại thông báo của app đó
function appKey() {
    const key = openedAppKey();
    return key && key !== 'main' ? key : null;
}

async function api(url, method = 'GET', body = null, signal = undefined) {
    const res = await xsrfFetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body ? JSON.stringify(body) : null,
        signal,
    });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return res.json();
}

async function refresh(force = false) {
    if (inflight) return inflight;
    if (!force && Date.now() - lastFetch < 10000) return Promise.resolve();
    inflight = (async () => {
        const abort = new AbortController();
        const stop = setTimeout(() => abort.abort(), FEED_TIMEOUT);
        try {
            // Tham số là `pwa`, không phải `app`: tường lửa của hosting chặn mọi địa chỉ có ?app= (lỗi 406)
            const pwa = appKey();
            const data = await api(route('notifications.feed', pwa ? { pwa } : {}), 'GET', null, abort.signal);
            const newest = data.items.reduce((m, n) => Math.max(m, n.id), 0);
            if (state.loaded) state.fresh = data.items.filter((n) => n.id > maxId && !n.read);
            maxId = Math.max(maxId, newest);
            state.items = data.items;
            state.unread = data.unread;
            state.pushEnabled = data.push_enabled !== false;
            state.loaded = true;
            state.failed = false;
            lastFetch = Date.now();
        } catch {
            state.failed = true; // mất mạng / hết phiên: lần sau hỏi lại
        } finally {
            clearTimeout(stop);
            inflight = null;
        }
    })();
    return inflight;
}

function schedule() {
    clearTimeout(timer);
    if (!users || document.visibilityState !== 'visible') return;
    timer = setTimeout(async () => {
        await refresh(true);
        schedule();
    }, POLL_MS);
}

function onVisibility() {
    if (document.visibilityState === 'visible') refresh().then(schedule);
    else clearTimeout(timer);
}

function onWorkerMessage(e) {
    if (e.data?.type === 'notification') refresh(true);
}

async function markRead(ids = null) {
    const list = ids ? state.items.filter((n) => ids.includes(n.id) && !n.read) : state.items.filter((n) => !n.read);
    if (ids && !list.length) return;
    list.forEach((n) => (n.read = true));
    state.unread = ids ? Math.max(0, state.unread - list.length) : 0;
    try {
        const app = appKey();
        await api(route('notifications.read'), 'POST', { ...(ids ? { ids } : {}), ...(app ? { app } : {}) });
    } catch {
        refresh(true);
    }
}

/* ---------- Thông báo đẩy ---------- */
const isIos = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

function urlB64ToUint8Array(b64) {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
}

// Kèm app đang mở để thông báo hiện đúng biểu tượng của app đã cài
const saveSubscription = (sub, more = {}) =>
    api(route('notifications.push.subscribe'), 'POST', { ...sub.toJSON(), app: openedAppKey(), device: deviceId(), ...more });

// Mã ngẫu nhiên của máy này, các app cài từ cùng trang web dùng chung: server nhờ đó không báo trùng ở 2 app
function deviceId() {
    try {
        let id = localStorage.getItem('pos.device');
        if (!id) {
            id = crypto.randomUUID();
            localStorage.setItem('pos.device', id);
        }
        return id;
    } catch {
        return null;
    }
}

// Android lấy tên trên thông báo theo phạm vi của service worker, nên app riêng có bản đăng ký riêng
async function currentSubscription() {
    const reg = await workerAt(openedAppScope());
    return reg ? reg.pushManager.getSubscription() : null;
}

async function subscribeAt(scope, key) {
    const reg = await registerWorker(scope);
    await whenActive(reg);
    return (await reg.pushManager.getSubscription()) ?? reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
}

/**
 * App riêng đã bật thông báo từ trước bằng đăng ký chung ('/'): chuyển sang đăng ký của app, người dùng không phải bật lại.
 * Đăng ký chung đang là của app chính thì giữ nguyên (server trả ok = false).
 */
async function moveFromShared() {
    const scope = openedAppScope();
    if (scope === '/' || Notification.permission !== 'granted') return null;
    const old = await (await workerAt('/'))?.pushManager.getSubscription();
    if (!old) return null;
    const sub = await subscribeAt(scope, old.options.applicationServerKey);
    let ok = false;
    try {
        ({ ok } = await saveSubscription(sub, { replaces: old.endpoint }));
    } finally {
        await (ok ? old : sub).unsubscribe(); // lỗi mạng: bỏ bản mới, lần mở sau thử lại
    }
    return ok ? sub : null;
}

async function checkPush(userId) {
    if (!window.isSecureContext) return (state.push = 'insecure');
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        return (state.push = isIos() && !isStandalone() ? 'ios-install' : 'unsupported');
    }
    if (Notification.permission === 'denied') return (state.push = 'denied');
    try {
        const sub = (await currentSubscription()) ?? (await moveFromShared());
        state.push = sub && Notification.permission === 'granted' ? 'on' : 'off';
        // Máy dùng chung: đăng nhập người khác thì chuyển việc nhận thông báo của máy này sang người đó
        const key = `push-owner:${userId}`;
        if (sub && !sessionStorage.getItem(key)) {
            await saveSubscription(sub);
            sessionStorage.setItem(key, '1');
        }
    } catch {
        state.push = 'off';
    }
}

async function enablePush() {
    state.pushError = '';
    state.push = 'busy';
    try {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            state.push = permission === 'denied' ? 'denied' : 'off';
            return;
        }
        const { push_key: key } = await api(route('notifications.feed', { key: 1 }));
        if (!key) throw new Error('Máy chủ chưa tạo được khóa thông báo.');
        const sub = await subscribeAt(openedAppScope(), urlB64ToUint8Array(key));
        await saveSubscription(sub);
        state.push = 'on';
    } catch (e) {
        state.pushError = e?.message ? `Không bật được: ${e.message}` : 'Không bật được thông báo trên máy này.';
        state.push = 'off';
    }
}

async function disablePush() {
    state.push = 'busy';
    try {
        const sub = await currentSubscription();
        if (sub) {
            await api(route('notifications.push.unsubscribe'), 'DELETE', { endpoint: sub.endpoint });
            await sub.unsubscribe();
        }
    } catch {
        // bỏ qua
    }
    state.push = 'off';
}

/** Gọi trong onMounted của layout; trả về hàm dọn dẹp cho onBeforeUnmount. */
function attach(userId) {
    users++;
    if (users === 1) {
        document.addEventListener('visibilitychange', onVisibility);
        refresh().then(schedule);
    }
    if (!listening && 'serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', onWorkerMessage);
        listening = true;
    }
    if (state.push === 'checking') checkPush(userId);
    return () => {
        users--;
        if (!users) {
            document.removeEventListener('visibilitychange', onVisibility);
            clearTimeout(timer);
        }
    };
}

export function useNotifications() {
    return { state, attach, refresh, markRead, enablePush, disablePush };
}
