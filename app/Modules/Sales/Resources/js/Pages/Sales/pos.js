import { xsrfFetch } from '@/utils/xsrfFetch';

/** Phần dùng chung của trang Bán hàng: loại mặt hàng, mẫu giao diện, gọi server, lưu trên trình duyệt. */

export const KINDS = {
    product: { label: 'Sản phẩm', icon: 'pi-box' },
    service: { label: 'Dịch vụ', icon: 'pi-heart' },
    combo: { label: 'Combo', icon: 'pi-gift' },
    course: { label: 'Liệu trình', icon: 'pi-calendar' },
};
export const kindOf = (item) => (item.type === 'package' ? item.kind || 'course' : item.type);

/**
 * Hai chữ cái đầu của tên, hiện thay ảnh khi mặt hàng chưa có ảnh ("Gội đầu dưỡng sinh" → "GĐ").
 * Bỏ phần giống nhau ở mọi gói ("Combo 5 lần massage cổ" → "MC") và chữ trong ngoặc để các mặt hàng khác nhau dễ phân biệt.
 */
export function initialsOf(name) {
    const full = String(name ?? '').replace(/\(.*?\)/g, ' ').trim();
    const short = full.replace(/^(combo|liệu trình|gói)\s+(\d+\s*(lần|buổi)\s*)?/i, '');
    const words = (short || full).split(/\s+/).filter((w) => /^\p{L}/u.test(w));
    return words.slice(0, 2).map((w) => [...w][0]).join('').toUpperCase() || (full[0] ?? '?').toUpperCase();
}

/** 4 mẫu giao diện (khớp SalesSettings::LAYOUTS). */
export const LAYOUTS = [
    { value: 'cards', label: 'Thẻ ảnh', note: 'Hàng hiện thành thẻ có ảnh. Hợp khi hàng đã chụp ảnh.' },
    { value: 'list', label: 'Danh sách gọn', note: 'Mỗi mặt hàng một dòng riêng, hiện đủ tên, ảnh nhỏ. Hợp khi tên hàng dài.' },
    { value: 'columns', label: 'Ba cột', note: 'Loại hàng nằm dọc bên trái, nút to dễ chạm. Hợp máy tính bảng cầm ngang.' },
    { value: 'scan', label: 'Quét mã', note: 'Đơn hàng chiếm phần lớn màn hình, tổng tiền to. Hợp quầy có máy quét mã vạch.' },
];
export const LAYOUT_KEY = 'pos.sales.layout'; // mẫu riêng của máy này, không có = theo cửa hàng

export const readStore = (key, fallback) => {
    try {
        const raw = localStorage.getItem(key);
        return raw ? JSON.parse(raw) : fallback;
    } catch {
        return fallback;
    }
};
export const writeStore = (key, value) => {
    try {
        if (value === null) localStorage.removeItem(key);
        else localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // trình duyệt chặn lưu trữ: bỏ qua
    }
};

const qtyFormat = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
export const fmtQty = (n) => qtyFormat.format(n);

/* ---------- Gọi server ---------- */
export async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}

/** Lỗi nhập liệu (422): `err.errors` = { khóa: câu báo lỗi đầu tiên }. */
async function post(url, body, headers = {}) {
    const res = await xsrfFetch(url, { method: 'POST', headers: { Accept: 'application/json', ...headers }, body });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const err = new Error(String(res.status));
        err.status = res.status;
        err.errors = null;
        if (res.status === 422 && data.errors) {
            err.errors = Object.fromEntries(Object.entries(data.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]));
        }
        throw err;
    }
    return data;
}
export const postJson = (url, body) => post(url, JSON.stringify(body), { 'Content-Type': 'application/json' });

/** Gửi dạng form, dùng khi có file ảnh. Ô trống (null) thì bỏ qua, đúng / sai gửi 1 / 0. */
export function postForm(url, data) {
    const body = new FormData();
    Object.entries(data).forEach(([k, v]) => {
        if (v !== null && v !== undefined) body.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v);
    });
    return post(url, body);
}
