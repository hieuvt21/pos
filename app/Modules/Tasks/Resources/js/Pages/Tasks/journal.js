/** Phần dùng chung của hai trang Nhật ký công việc (danh sách nhân viên, trang riêng từng người). */

/** Kỳ đang xem ở dạng tham số địa chỉ trang; "Hôm nay" là mặc định nên không ghi. */
export function periodQuery(period) {
    const key = period.period ?? period.key; // sự kiện của PeriodBar dùng `period`, dữ liệu trang dùng `key`
    if (key === 'today') return {};
    return key === 'custom' ? { period: key, from: period.from, to: period.to } : { period: key };
}

/** Nút Quay lại ở chi tiết việc trở về đúng trang nhật ký đang xem (Show.vue đọc khóa này). */
export const rememberList = (url) => url.startsWith('/task-journal') && sessionStorage.setItem('pos.tasks.list', url);
