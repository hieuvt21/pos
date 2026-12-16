// Quy tắc hiển thị số điện thoại toàn phần mềm: xxxx.xxx.xxx ('0912345678' -> '0912.345.678').
// Dùng formatPhone() ở MỌI chỗ hiện số điện thoại (danh sách, chi tiết, hóa đơn in, POS...).
// Số không phải 10 chữ số (máy bàn, số nước ngoài) thì giữ nguyên như đã nhập.
export function formatPhone(value) {
    const raw = String(value ?? '').trim();
    const d = raw.replace(/\D/g, '');
    if (d.length > 10) return raw;
    if (d.length <= 4) return d;
    if (d.length <= 7) return `${d.slice(0, 4)}.${d.slice(4)}`;
    return `${d.slice(0, 4)}.${d.slice(4, 7)}.${d.slice(7)}`;
}
