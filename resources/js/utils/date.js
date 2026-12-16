// Ngày dạng chuỗi 'YYYY-MM-DD' (giống server gửi/nhận), tính theo giờ máy, không lệch múi giờ.

const two = (n) => String(n).padStart(2, '0');
const WEEKDAYS = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];

/** Date -> 'YYYY-MM-DD'. */
export function toYmd(date) {
    return `${date.getFullYear()}-${two(date.getMonth() + 1)}-${two(date.getDate())}`;
}

/** 'YYYY-MM-DD' -> Date (0 giờ, giờ máy). Chuỗi sai trả null. */
export function parseYmd(ymd) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd ?? ''));
    return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
}

/** Cộng (trừ) số ngày vào 'YYYY-MM-DD'. */
export function addDays(ymd, days) {
    const d = parseYmd(ymd);
    if (!d) return null;
    d.setDate(d.getDate() + Number(days || 0));
    return toYmd(d);
}

/**
 * Cộng số tháng vào 'YYYY-MM-DD', KHÔNG tràn sang tháng sau (giống addMonthsNoOverflow của Carbon ở server):
 * 16/12 + 1 tháng = 16/01; 31/01 + 1 tháng = 28/02 (năm nhuận 29/02).
 */
export function addMonths(ymd, months) {
    const d = parseYmd(ymd);
    if (!d) return null;
    const day = d.getDate();
    d.setDate(1);
    d.setMonth(d.getMonth() + Number(months || 0));
    const lastDay = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
    d.setDate(Math.min(day, lastDay));
    return toYmd(d);
}

/** Số ngày từ `from` đến `to` (cả hai dạng 'YYYY-MM-DD'). */
export function daysBetween(from, to) {
    const a = parseYmd(from);
    const b = parseYmd(to);
    if (!a || !b) return null;
    return Math.round((b - a) / 86400000);
}

/** 'YYYY-MM-DD' -> 'dd/mm/yyyy'. */
export function formatYmd(ymd) {
    const d = parseYmd(ymd);
    return d ? `${two(d.getDate())}/${two(d.getMonth() + 1)}/${d.getFullYear()}` : '';
}

/** 'YYYY-MM-DD' -> 'Thứ hai, 14/12/2026'. */
export function longDate(ymd) {
    const d = parseYmd(ymd);
    return d ? `${WEEKDAYS[d.getDay()]}, ${formatYmd(ymd)}` : '';
}

/** Hôm nay / Ngày mai / Hôm qua / Thứ hai... so với `today`. */
export function relativeDay(ymd, today) {
    const diff = daysBetween(today, ymd);
    if (diff === 0) return 'Hôm nay';
    if (diff === 1) return 'Ngày mai';
    if (diff === -1) return 'Hôm qua';
    const d = parseYmd(ymd);
    return d ? WEEKDAYS[d.getDay()] : '';
}
