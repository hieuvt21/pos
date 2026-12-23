/** Chép chữ vào bộ nhớ tạm. Trang không có https thì trình duyệt khóa `navigator.clipboard`, dùng cách cũ. Trả về true khi chép được. */
export async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        const box = document.createElement('textarea');
        box.value = text;
        box.setAttribute('readonly', '');
        box.style.cssText = 'position:fixed;top:0;opacity:0';
        // Đặt trong hộp thoại đang mở: ngoài hộp thì bị bẫy tiêu điểm của hộp giành lại
        (document.activeElement?.closest('[role="dialog"], [role="complementary"]') ?? document.body).appendChild(box);
        box.select();
        const ok = document.execCommand('copy');
        box.remove();
        return ok;
    }
}
