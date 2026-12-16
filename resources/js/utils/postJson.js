import { xsrfFetch } from './xsrfFetch';

/**
 * Gọi POST trả JSON (kèm cookie đăng nhập + XSRF, tự gửi lại khi gặp 419), dùng cho nút "Gửi thử", "Tìm nhóm", "Kết nối Telegram"...
 * Trả về { ok, message?, errors? } — lỗi 422 trả `errors` (mỗi ô một câu), lỗi khác trả `message` tiếng Việt.
 */
export async function postJson(url, body = {}) {
    let res;
    try {
        res = await xsrfFetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(body),
        });
    } catch {
        return { ok: false, message: 'Không gửi được yêu cầu. Kiểm tra mạng.' };
    }
    const data = await res.json().catch(() => ({}));
    if (res.status === 422) {
        const errors = Object.fromEntries(Object.entries(data.errors ?? {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
        return { ok: false, errors, message: 'Chưa gửi được: kiểm tra lại các ô báo đỏ.' };
    }
    if (res.status === 419) return { ok: false, message: 'Trang để lâu nên đã hết hạn. Tải lại trang rồi thử lại.' };
    if (res.status === 429) return { ok: false, message: 'Bấm quá nhanh, đợi một phút rồi thử lại.' };
    if (!res.ok) return { ok: false, message: `Lỗi máy chủ (${res.status}).` };
    return data;
}
