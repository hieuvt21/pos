// Loại mặt hàng trên hóa đơn. 'package' chỉ còn khi mẫu gói không tìm thấy (dữ liệu cũ).
const LABELS = { product: 'Sản phẩm', service: 'Dịch vụ', combo: 'Combo', course: 'Liệu trình', package: 'Gói' };

export const typeLabel = (tag) => LABELS[tag] ?? tag;

/** "Sử dụng Combo gội đầu lần 2": giữ "lần 2" không bị ngắt đôi khi xuống dòng. */
export const keepTurn = (title) => title.replace(/ (\S+)$/, '\u00A0$1');
