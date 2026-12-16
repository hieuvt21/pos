/**
 * Gọi POST trả JSON (kèm cookie đăng nhập + XSRF), dùng cho nút "Gửi thử", "Tìm nhóm", "Kết nối Telegram"...
 * Trả về { ok, message?, errors? } — lỗi 422 trả `errors` (mỗi ô một câu), lỗi khác trả `message` tiếng Việt.
 */
function xsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export async function postJson(url, body = {}) {
    let res;
    try {
        res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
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
    if (res.status === 429) return { ok: false, message: 'Bấm quá nhanh, đợi một phút rồi thử lại.' };
    if (!res.ok) return { ok: false, message: `Lỗi máy chủ (${res.status}).` };
    return data;
}
