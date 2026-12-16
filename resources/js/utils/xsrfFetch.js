/**
 * fetch kèm cookie đăng nhập + mã chống giả mạo (XSRF) cho yêu cầu không phải GET.
 * Gặp 419 (trang để lâu, mã đã cũ): tải ngầm lại trang hiện tại để lấy mã mới rồi gửi lại một lần.
 * Đăng nhập vẫn còn nhờ cookie ghi nhớ, nên người dùng không thấy lỗi.
 */
export function xsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

function send(url, options) {
    const method = (options.method ?? 'GET').toUpperCase();
    return fetch(url, {
        ...options,
        credentials: 'same-origin',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers ?? {}),
            ...(method !== 'GET' ? { 'X-XSRF-TOKEN': xsrf() } : {}),
        },
    });
}

export async function xsrfFetch(url, options = {}) {
    const res = await send(url, options);
    if (res.status !== 419) return res;

    // HEAD: chạy như GET (máy chủ gửi lại cookie XSRF mới) nhưng không tải nội dung trang
    await fetch(window.location.href, { method: 'HEAD', credentials: 'same-origin' }).catch(() => {});
    return send(url, options);
}
