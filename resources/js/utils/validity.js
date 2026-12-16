// Thời hạn theo THÁNG hoặc NGÀY (hạn sử dụng, bảo hành, nhắc lại của combo / liệu trình, gia hạn gói).
// Quy tắc giống `Core\Support\Validity` ở server.
import { addDays, addMonths, daysBetween } from '@/utils/date';

export const VALIDITY_MAX = { month: 120, day: 3650 };
// "Nhắc lại sau" của mẫu gói: tối đa khoảng 1 năm (Validity::REMIND_MAX)
export const REMIND_MAX = { month: 12, day: 365 };

/** 'month' -> 'tháng', 'day' -> 'ngày'. */
export const unitLabel = (unit) => (unit === 'month' ? 'tháng' : 'ngày');

/** 'YYYY-MM-DD' + `qty` tháng hoặc ngày. Tháng không tràn: 31/01 + 1 tháng = 28/02. */
export function addValidity(ymd, qty, unit) {
    if (!ymd || !qty) return null;
    return unit === 'month' ? addMonths(ymd, qty) : addDays(ymd, qty);
}

/** { qty, unit } -> "1 tháng" / "7 ngày"; rỗng nếu không có. */
export const durationLabel = (d) => (d?.qty ? `${d.qty} ${unitLabel(d.unit)}` : '');

/** Số ngày từ `ymd` đến `ymd` + { qty, unit } (để điền ô "sau N ngày"); null nếu không có. Vd. 16/12 + 1 tháng = 31 ngày. */
export function daysAfter(ymd, d) {
    const to = addValidity(ymd, d?.qty, d?.unit);
    return to ? daysBetween(ymd, to) : null;
}

/** Số ngày còn dùng được -> chữ: 0 = "hết hạn hôm nay", 5 = "còn 5 ngày"; null (không hạn) = ''. */
export function daysLeftLabel(daysLeft) {
    if (daysLeft === null || daysLeft === undefined) return '';
    return daysLeft <= 0 ? 'hết hạn hôm nay' : `còn ${daysLeft} ngày`;
}
