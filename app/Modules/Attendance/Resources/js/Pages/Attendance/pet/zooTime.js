/**
 * Giờ và dịp của cảnh Vườn thú (25/12/2026, đợt 2): ngày / đêm theo giờ Việt Nam, Tết và Trung thu theo âm lịch, ngày mưa.
 * Âm lịch tính theo thuật toán của Hồ Ngọc Đức (múi giờ +7), dùng được cho mọi năm, không cần bảng ngày.
 */
const TZ = 7;
const PI = Math.PI;

function jdFromDate(dd, mm, yy) {
    const a = Math.floor((14 - mm) / 12);
    const y = yy + 4800 - a;
    const m = mm + 12 * a - 3;
    return dd + Math.floor((153 * m + 2) / 5) + 365 * y + Math.floor(y / 4) - Math.floor(y / 100) + Math.floor(y / 400) - 32045;
}
function newMoonDay(k) {
    const T = k / 1236.85;
    const T2 = T * T;
    const T3 = T2 * T;
    const dr = PI / 180;
    let jd1 = 2415020.75933 + 29.53058868 * k + 0.0001178 * T2 - 0.000000155 * T3;
    jd1 += 0.00033 * Math.sin((166.56 + 132.87 * T - 0.009173 * T2) * dr);
    const M = 359.2242 + 29.10535608 * k - 0.0000333 * T2 - 0.00000347 * T3;
    const Mpr = 306.0253 + 385.81691806 * k + 0.0107306 * T2 + 0.00001236 * T3;
    const F = 21.2964 + 390.67050646 * k - 0.0016528 * T2 - 0.00000239 * T3;
    let c1 = (0.1734 - 0.000393 * T) * Math.sin(M * dr) + 0.0021 * Math.sin(2 * dr * M);
    c1 = c1 - 0.4068 * Math.sin(Mpr * dr) + 0.0161 * Math.sin(dr * 2 * Mpr);
    c1 -= 0.0004 * Math.sin(dr * 3 * Mpr);
    c1 = c1 + 0.0104 * Math.sin(dr * 2 * F) - 0.0051 * Math.sin(dr * (M + Mpr));
    c1 = c1 - 0.0074 * Math.sin(dr * (M - Mpr)) + 0.0004 * Math.sin(dr * (2 * F + M));
    c1 = c1 - 0.0004 * Math.sin(dr * (2 * F - M)) - 0.0006 * Math.sin(dr * (2 * F + Mpr));
    c1 = c1 + 0.001 * Math.sin(dr * (2 * F - Mpr)) + 0.0005 * Math.sin(dr * (2 * Mpr + M));
    const deltat = T < -11 ? 0.001 + 0.000839 * T + 0.0002261 * T2 - 0.00000845 * T3 - 0.000000081 * T * T3 : -0.000278 + 0.000265 * T + 0.000262 * T2;
    return Math.floor(jd1 + c1 - deltat + 0.5 + TZ / 24);
}
function sunLongitude(jdn) {
    const T = (jdn - 2451545.5 - TZ / 24) / 36525;
    const T2 = T * T;
    const dr = PI / 180;
    const M = 357.5291 + 35999.0503 * T - 0.0001559 * T2 - 0.00000048 * T * T2;
    const L0 = 280.46645 + 36000.76983 * T + 0.0003032 * T2;
    let DL = (1.9146 - 0.004817 * T - 0.000014 * T2) * Math.sin(dr * M);
    DL = DL + (0.019993 - 0.000101 * T) * Math.sin(dr * 2 * M) + 0.00029 * Math.sin(dr * 3 * M);
    let L = (L0 + DL) * dr;
    L -= PI * 2 * Math.floor(L / (PI * 2));
    return Math.floor((L / PI) * 6);
}
function lunarMonth11(yy) {
    const off = jdFromDate(31, 12, yy) - 2415021;
    const k = Math.floor(off / 29.530588853);
    const nm = newMoonDay(k);
    return sunLongitude(nm) >= 9 ? newMoonDay(k - 1) : nm;
}
function leapMonthOffset(a11) {
    const k = Math.floor((a11 - 2415021.076998695) / 29.530588853 + 0.5);
    let last;
    let i = 1;
    let arc = sunLongitude(newMoonDay(k + i));
    do {
        last = arc;
        i++;
        arc = sunLongitude(newMoonDay(k + i));
    } while (arc !== last && i < 14);
    return i - 1;
}

/** Ngày âm lịch của ngày dương (dd, mm, yy): { day, month, year, leap }. */
export function lunarDate(dd, mm, yy) {
    const dayNumber = jdFromDate(dd, mm, yy);
    const k = Math.floor((dayNumber - 2415021.076998695) / 29.530588853);
    let monthStart = newMoonDay(k + 1);
    if (monthStart > dayNumber) monthStart = newMoonDay(k);
    let a11 = lunarMonth11(yy);
    let b11 = a11;
    let year;
    if (a11 >= monthStart) {
        year = yy;
        a11 = lunarMonth11(yy - 1);
    } else {
        year = yy + 1;
        b11 = lunarMonth11(yy + 1);
    }
    const day = dayNumber - monthStart + 1;
    const diff = Math.floor((monthStart - a11) / 29);
    let leap = false;
    let month = diff + 11;
    if (b11 - a11 > 365) {
        const leapDiff = leapMonthOffset(a11);
        if (diff >= leapDiff) {
            month = diff + 10;
            leap = diff === leapDiff;
        }
    }
    if (month > 12) month -= 12;
    if (month >= 11 && diff < 4) year -= 1;
    return { day, month, year, leap };
}

/** Dịp của ngày dương: 'tet' (23 tháng Chạp → mùng 10 tháng Giêng), 'trungthu' (10 → 16 tháng 8 âm lịch) hoặc null. */
export function festival(dd, mm, yy) {
    const l = lunarDate(dd, mm, yy);
    if ((l.month === 12 && l.day >= 23) || (l.month === 1 && !l.leap && l.day <= 10)) return 'tet';
    if (l.month === 8 && !l.leap && l.day >= 10 && l.day <= 16) return 'trungthu';
    return null;
}

/** Buổi theo giờ (phút trong ngày): bình minh 5:30–6:00, ngày 6:00–17:30, chạng vạng 17:30–18:30, đêm 18:30–5:30. */
export function phaseOf(min) {
    if (min >= 330 && min < 360) return 'dawn';
    if (min >= 360 && min < 1050) return 'day';
    if (min >= 1050 && min < 1110) return 'dusk';
    return 'night';
}

/** Ngày có mưa nhẹ: khoảng 1/7 số ngày, chọn theo hạt giống của ngày (mọi máy cùng kết quả). */
export function rainyDay(dd, mm, yy) {
    let h = (yy * 373 + mm * 31 + dd) >>> 0;
    h = Math.imul(h ^ (h >>> 13), 0x5bd1e995) >>> 0;
    h ^= h >>> 15;
    return h % 7 === 0;
}

/**
 * Cảnh lúc này theo giờ Việt Nam. `serverNow`: giờ máy chủ (ISO) lúc tải trang, để máy có đồng hồ sai vẫn đúng giờ;
 * `loadedAt`: Date.now() lúc tải trang. `tryParams` (chỉ quản trị): { gio: 'HH:MM', dip: 'tet' | 'trungthu', mua: '1' | 'cauvong' }.
 */
export function zooNow(serverNow, loadedAt, tryParams = {}) {
    const base = Date.parse(serverNow);
    const ms = Number.isFinite(base) ? base + (Date.now() - loadedAt) : Date.now();
    const vn = new Date(ms + TZ * 3600 * 1000); // đọc bằng getUTC*: giờ Việt Nam (không có giờ mùa hè)
    const dd = vn.getUTCDate();
    const mm = vn.getUTCMonth() + 1;
    const yy = vn.getUTCFullYear();
    let min = vn.getUTCHours() * 60 + vn.getUTCMinutes();
    const sec = min * 60 + vn.getUTCSeconds();
    const m = /^(\d{1,2}):?(\d{2})?$/.exec(tryParams.gio ?? '');
    if (m) min = (Number(m[1]) % 24) * 60 + Math.min(59, Number(m[2] ?? 0));
    const fest = ['tet', 'trungthu'].includes(tryParams.dip) ? tryParams.dip : festival(dd, mm, yy);
    // Mưa lặp mỗi 2 phút theo đồng hồ (mọi máy cùng nhịp); thử: mua=1 bắt đầu bằng mưa, mua=cauvong bắt đầu ở cầu vồng
    const rainDelay = tryParams.mua === '1' ? 0 : tryParams.mua === 'cauvong' ? -23 : -(sec % 120);
    return { phase: phaseOf(min), fest, rain: !!tryParams.mua || rainyDay(dd, mm, yy), rainDelay, day: `${yy}-${mm}-${dd}` };
}
