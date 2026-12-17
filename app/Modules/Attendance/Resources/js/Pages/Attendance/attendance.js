import { onBeforeUnmount, reactive } from 'vue';

/* Tiện ích dùng chung cho các trang Chấm công. */

export const PLACE_LABEL = { office: 'Tại cửa hàng', away: 'Công tác', unknown: 'Chưa rõ vị trí' };
export const PLACE_SEVERITY = { office: 'success', away: 'warn', unknown: 'secondary' };
export const PLACE_ICON = { office: 'pi pi-building', away: 'pi pi-car', unknown: 'pi pi-question-circle' };

/** Khoảng cách (mét) giữa hai tọa độ (haversine), giống server. */
export function distance(lat1, lng1, lat2, lng2) {
    const r = 6371000;
    const rad = (d) => (d * Math.PI) / 180;
    const a = Math.sin(rad(lat2 - lat1) / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(rad(lng2 - lng1) / 2) ** 2;
    return 2 * r * Math.asin(Math.min(1, Math.sqrt(a)));
}

/** Phân loại như server: trong bán kính / ngoài kể cả trừ sai số / chưa rõ. */
export function classify(coords, shop) {
    if (!coords || shop?.lat == null || shop?.lng == null) return { place: 'unknown', distance: null };
    const d = distance(shop.lat, shop.lng, coords.lat, coords.lng);
    const place = d <= shop.radius ? 'office' : d - (coords.accuracy || 0) > shop.radius ? 'away' : 'unknown';
    return { place, distance: Math.round(d) };
}

/** Giờ 'HH:MM' có trong khung cho phép chấm công không (đến < từ = qua đêm; để trống = không giới hạn). Giống AttendanceSettings::inWindow. */
export function inWindow(hm, from, to) {
    if (from && to) return from <= to ? hm >= from && hm <= to : hm >= from || hm <= to;
    if (from) return hm >= from;
    if (to) return hm <= to;
    return true;
}

/** "35 m" / "3,2 km". */
export function meters(m) {
    if (m == null) return '';
    return m < 1000 ? `${m} m` : `${(Math.round(m / 100) / 10).toLocaleString('vi-VN')} km`;
}

/** 525 -> "8 giờ 45 phút". */
export function duration(min) {
    if (min == null) return '';
    const h = Math.floor(min / 60);
    const m = min % 60;
    if (!h) return `${m} phút`;
    return m ? `${h} giờ ${m} phút` : `${h} giờ`;
}

/** Số công / số giờ gọn: 1, 0,5, 8,5. */
export function num(v) {
    return Number(v ?? 0).toLocaleString('vi-VN', { maximumFractionDigits: 2 });
}

export const mapUrl = (lat, lng) => `https://www.google.com/maps?q=${lat},${lng}`;

export const WEEKDAY_SHORT = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

/** 'YYYY-MM' -> 'Tháng 12/2026'; cộng/trừ tháng. */
export function monthLabel(ym) {
    const [y, m] = ym.split('-');
    return `Tháng ${Number(m)}/${y}`;
}
export function addMonth(ym, n) {
    const [y, m] = ym.split('-').map(Number);
    const d = new Date(y, m - 1 + n, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

/**
 * Lấy vị trí hiện tại bằng GPS của máy. Theo dõi tối đa 30 giây, giữ kết quả chính xác nhất,
 * dừng sớm khi sai số đã nhỏ. Trình duyệt chỉ cho lấy vị trí trên trang https.
 */
export function useGeolocation() {
    const geo = reactive({ status: 'idle', coords: null, error: '' }); // idle | locating | ok | error
    let watchId = null;
    let timer = null;
    let fixedAt = 0;
    const waiters = [];

    const messages = {
        1: 'Bạn chưa cho phép lấy vị trí. Mở cài đặt trình duyệt, cho phép trang này dùng vị trí rồi thử lại.',
        2: 'Không xác định được vị trí. Hãy bật định vị (GPS) trên điện thoại.',
        3: 'Lấy vị trí quá lâu. Hãy thử lại ở chỗ thoáng hơn.',
    };

    function stop() {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        clearTimeout(timer);
        if (geo.status === 'locating') geo.status = geo.coords ? 'ok' : 'error';
        if (geo.status === 'error' && !geo.error) geo.error = messages[3];
        flush();
    }

    function flush() {
        while (waiters.length) waiters.shift()();
    }

    function start() {
        if (!('geolocation' in navigator)) {
            Object.assign(geo, { status: 'error', error: 'Trình duyệt này không hỗ trợ lấy vị trí.' });
            return;
        }
        if (!window.isSecureContext) {
            Object.assign(geo, { status: 'error', error: 'Trang cần mở bằng địa chỉ https:// thì mới lấy được vị trí.' });
            return;
        }
        if (watchId !== null) return;
        geo.status = 'locating';
        geo.error = '';
        watchId = navigator.geolocation.watchPosition(
            (pos) => {
                const c = { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: Math.round(pos.coords.accuracy) };
                // Giữ kết quả chính xác hơn; kết quả cũ hơn 15 giây thì thay luôn
                if (!geo.coords || c.accuracy <= geo.coords.accuracy || Date.now() - fixedAt > 15000) {
                    geo.coords = c;
                    fixedAt = Date.now();
                }
                flush();
                if (c.accuracy <= 25) stop();
            },
            (err) => {
                if (!geo.coords) {
                    geo.error = messages[err.code] ?? messages[2];
                    stop();
                    geo.status = 'error';
                }
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 },
        );
        timer = setTimeout(stop, 30000);
    }

    function refresh() {
        stop();
        geo.coords = null;
        start();
    }

    /** Chờ có vị trí đầu tiên (tối đa `ms`); trả về tọa độ hoặc null. */
    function waitForFix(ms = 8000) {
        if (geo.coords || geo.status === 'error' || geo.status === 'idle') return Promise.resolve(geo.coords);
        return new Promise((resolve) => {
            const t = setTimeout(() => resolve(geo.coords), ms);
            waiters.push(() => {
                clearTimeout(t);
                resolve(geo.coords);
            });
        });
    }

    onBeforeUnmount(stop);

    return { geo, start, stop, refresh, waitForFix };
}

/** 'YYYY-MM-DD HH:MM' -> '16/12 09:30'. */
export const shortAt = (at) => (at ? `${at.slice(8, 10)}/${at.slice(5, 7)} ${at.slice(11, 16)}` : '');

/** Một lần sửa trên bảng công (chấm vàng): ai sửa, lúc nào, lý do. */
export function editText(e) {
    const why = e.note ? `: “${e.note}”` : '';
    if (e.action === 'request') return `${e.requested_by ?? 'Nhân viên'} xin sửa${why} · ${e.by} duyệt ${shortAt(e.at)}`;
    if (e.action === 'manual') return `${e.by} thêm công ${shortAt(e.at)}${why}`;
    return `${e.by} sửa giờ ${shortAt(e.at)}${why}`;
}

/** Lượt chấm (dạng trả về từ server) -> dạng gọn cho khung Sửa công. */
export const toRec = (r) => ({
    id: r.id,
    mode: r.mode,
    shift_id: r.shift_id,
    shift_name: r.shift_name,
    in: r.in.at,
    out: r.out?.at ?? null,
    rejected: r.status === 'rejected',
});

export const REQUEST_SEVERITY = { pending: 'warn', approved: 'success', rejected: 'danger', cancelled: 'secondary' };
