/** Phần dùng chung của trang Bán hàng: loại mặt hàng, mẫu giao diện, lưu trên trình duyệt. */

export const KINDS = {
    product: { label: 'Sản phẩm', icon: 'pi-box' },
    service: { label: 'Dịch vụ', icon: 'pi-heart' },
    combo: { label: 'Combo', icon: 'pi-gift' },
    course: { label: 'Liệu trình', icon: 'pi-calendar' },
};
export const kindOf = (item) => (item.type === 'package' ? item.kind || 'course' : item.type);

/** 4 mẫu giao diện (khớp SalesSettings::LAYOUTS). */
export const LAYOUTS = [
    { value: 'cards', label: 'Thẻ ảnh', note: 'Hàng hiện thành thẻ có ảnh. Hợp khi hàng đã chụp ảnh.' },
    { value: 'list', label: 'Danh sách gọn', note: 'Không ảnh, mỗi mặt hàng một dòng. Hợp khi có nhiều hàng.' },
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

export const fmtQty = (n) => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format(n);
