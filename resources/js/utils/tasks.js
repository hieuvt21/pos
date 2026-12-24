// Dùng chung cho các màn Giao việc (trang Công việc, Nhật ký, hóa đơn, hộp Giao việc).
import { formatYmd, relativeDay } from './date';

/** Màu nhãn (PrimeVue Tag) theo trạng thái việc. */
export const TASK_SEVERITY = { pending: 'warn', accepted: 'info', declined: 'danger', done: 'success', cancelled: 'secondary' };

/** Biểu tượng trạng thái của từng người trong việc. */
export const STAFF_ICON = { pending: 'pi pi-clock', accepted: 'pi pi-check-circle', declined: 'pi pi-times-circle' };

/** Mở Google Maps chỉ đường tới địa chỉ này (app bản đồ trên điện thoại tự nhận đường dẫn). */
export const mapsUrl = (address) => `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(address)}`;

/** '09:30, Hôm nay 25/12/2026' / 'Thứ hai 28/12/2026'. */
export function taskWhen(task, today) {
    const day = `${relativeDay(task.date, today)} ${formatYmd(task.date)}`;
    return task.time ? `${task.time}, ${day}` : day;
}

const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });

/** 'Máy lọc nước × 2 Cái (Màu: Đen)'. */
export const itemText = (i) => `${i.name}${i.options ? ` (${i.options})` : ''} × ${nf.format(i.quantity)}${i.unit ? ` ${i.unit}` : ''}`;
