/**
 * Bố trí cây, hoa, ao và thú nhỏ trang trí trong chuồng Vườn thú (25/12/2026). Không thuộc game, không lưu dữ liệu, không bấm được.
 * - Đứng yên: cây xanh dọc hàng rào sau và hai bên, hướng dương sau rào, ao nhỏ (có cá bơi) giữa hàng rào sau,
 *   bụi hoa / cỏ / nấm dọc hàng rào trước (nửa dưới khuất sau rào). Lớp vẽ theo chân hình (z = y) như thú.
 * - Chạy (CSS animation, không dùng JS mỗi khung hình): bướm bay lượn, chim sẻ bay vào đáp xuống mổ rồi bay đi,
 *   gà con đi lại mổ thóc, ốc sên bò rất chậm, cá bơi trong ao. Màn rộng 10 con, điện thoại 7 con.
 * - Không đặt đè lên đồ chơi, ổ trứng; số giả ngẫu nhiên có hạt giống cố định nên mở lại vẫn cùng bố cục.
 *
 * Trả về { pond, statics, movers }: mỗi mục có sẵn `style` (vị trí, lớp vẽ, biến CSS cho keyframes trong zoo.css).
 */
export function placeDecor({ W, H, wide, toys = [], nest = null, top, bottom, edge }) {
    if (!W || !H) return { pond: null, statics: [], movers: [] };
    let seed = 2512;
    const rnd = () => {
        seed = (seed * 9301 + 49297) % 233280;
        return seed / 233280;
    };
    const between = (a, b) => a + rnd() * (b - a);
    const px = (n) => `${Math.round(n)}px`;
    const S = wide
        ? { tree: 76, pond: 120, bush: 42, sun: 46, mush: 32, grass: 32, chick: 32, bird: 30, fly: 28, snail: 28, fish: 17 }
        : { tree: 56, pond: 86, bush: 32, sun: 36, mush: 26, grass: 26, chick: 26, bird: 24, fly: 22, snail: 22, fish: 12 }; // khung 40×40, hình chiếm khoảng 60–90% khung

    // Vùng cấm: đồ chơi (bóng có đường lăn), ổ trứng; sau đó thêm ao và các món đã đặt
    const hard = toys.map((t) => (t.key === 'ball' ? { x: t.x - t.w / 2 - 30, y: t.y - t.h - 6, w: t.w + 60, h: t.h + 12 } : { x: t.x - 6, y: t.y - 6, w: t.w + 12, h: t.h + 12 }));
    if (nest) hard.push({ x: nest.x - 6, y: nest.y - 6, w: nest.w + 12, h: nest.h + 12 });
    const soft = [];
    const overlap = (r, list) => list.some((b) => r.x < b.x + b.w && r.x + r.w > b.x && r.y < b.y + b.h && r.y + r.h > b.y);
    const box = (x, y, s) => ({ x: x - s * 0.45, y: y - s * 0.9, w: s * 0.9, h: s * 0.9 }); // phần có hình của khung 40×40, chân ở (x, y)

    const statics = [];
    /** Đặt một món đứng yên, chân ở (x, y). `near`: chỉ tránh đồ chơi / ổ / ao (được đứng sát cây). */
    function put(kind, x, y, s, tint = 0, near = false) {
        const r = box(x, y, s);
        if (x < -s * 0.3 || x > W + s * 0.3 || overlap(r, hard) || (!near && overlap(r, soft))) return false;
        soft.push(r);
        statics.push({ kind, s, tint, style: { left: px(x - s / 2), top: px(y - s), zIndex: Math.round(y) } });
        return true;
    }

    // Ao giữa hàng rào sau (mép trên mặt nước cách rào 2px); cá bơi qua lại trong ao
    let pond = null;
    const P = S.pond;
    const py = top + 2 + P * 0.675;
    for (const f of [0.5, 0.42, 0.58, 0.34, 0.66]) {
        const x = W * f;
        const r = { x: x - P * 0.48, y: py - P * 0.68, w: P * 0.96, h: P * 0.66 };
        if (x - P / 2 < edge || x + P / 2 > W - edge || overlap(r, hard)) continue;
        hard.push(r);
        const fish = Array.from({ length: wide ? 2 : 1 }, (_, i) => {
            const F = S.fish;
            const d = P * 0.62 - F;
            return {
                s: F,
                tint: i,
                style: { left: px(P * 0.19), top: px(P * (i ? 0.66 : 0.56) - F / 2), '--d': px(d), animationDuration: `${(8 + i * 3.5).toFixed(1)}s`, animationDelay: `${(-i * 4.3).toFixed(1)}s` },
            };
        });
        pond = { s: P, fish, style: { left: px(x - P / 2), top: px(py - P), zIndex: Math.round(py) } };
        break;
    }

    // Cây xanh dọc hàng rào sau (tán che một phần rào), xen hướng dương
    const T = S.tree;
    const backY = top + T * 0.7;
    let n = 0;
    for (const f of [0.22, 0.78, 0.36, 0.64, 0.1, 0.9, 0.5]) {
        if (n >= (wide ? 3 : 2)) break;
        if (put('cay', W * f + between(-8, 8), backY + between(-3, 3), T, n % 3)) n++;
    }
    n = 0;
    for (const f of [0.3, 0.7, 0.16, 0.84]) {
        if (n >= (wide ? 2 : 1)) break;
        if (put('huongduong', W * f, top + S.sun * 0.78, S.sun)) n++;
    }

    // Cây hai bên (lấn ra ngoài một chút như cây ngoài chuồng nghiêng vào), cạnh gốc có nấm / cỏ
    if (H >= 360) {
        const ts = Math.round(T * (wide ? 1 : 0.9));
        [
            [edge + ts * 0.22, 1],
            [W - edge - ts * 0.22, 2],
        ].forEach(([x, tint], side) => {
            for (const f of [0.5, 0.42, 0.6, 0.34, 0.68]) {
                const y = top + (H - top - bottom) * f;
                if (put('cay', x, y, ts, tint)) {
                    put(side ? 'co' : 'nam', x + (side ? -1 : 1) * ts * 0.42, y + 4, side ? S.grass : S.mush, 0, true);
                    break;
                }
            }
        });
    }

    // Dọc hàng rào trước: bụi hoa, cỏ, nấm, hướng dương (chân khuất sau rào)
    const front = ['buihoa', 'co', 'nam', 'huongduong', 'buihoa', 'co', 'buihoa', 'nam'];
    const fy = H - bottom + 3;
    const cnt = wide ? 7 : 4;
    for (let i = 0; i < cnt; i++) {
        const kind = front[i % front.length];
        const s = { buihoa: S.bush, co: S.grass, nam: S.mush, huongduong: S.sun }[kind];
        put(kind, edge + ((W - 2 * edge) * (i + 0.5)) / cnt + between(-10, 10), fy, s, i % 3);
    }

    // ---- Thú nhỏ chạy ----
    const movers = [];
    const groundY0 = Math.max(top + 120, H * 0.5);
    const groundY1 = H - bottom - 14;
    const freeAt = (x, y, s) => !overlap(box(x, y, s), hard);
    const corner = (x, y, s) => [px(x - s / 2), px(y - s)];
    const mover = (kind, s, z, vars, dur, extra = {}) => {
        const style = { zIndex: z, animationDuration: `${dur.toFixed(1)}s`, animationDelay: `${(-rnd() * dur).toFixed(1)}s` };
        Object.entries(vars).forEach(([k, v]) => (style[`--${k}`] = v));
        const [rx, ry] = extra.rest ?? [vars.x0, vars.y0];
        style.transform = `translate(${rx}, ${ry})`; // giảm chuyển động: đứng yên ở điểm này
        movers.push({ kind, s, tint: extra.tint ?? 0, style, inner: { animationDuration: style.animationDuration, animationDelay: style.animationDelay } });
    };

    // Bướm: vòng lượn sóng 8 điểm ở nửa trên chuồng, bay trên đầu thú
    for (let i = 0; i < (wide ? 3 : 2); i++) {
        const s = S.fly;
        const cx = W * between(0.25, 0.75);
        const cy = top + 40 + (H - top - bottom) * between(0.05, 0.35);
        const rx = W * between(0.14, 0.24);
        const ry = between(30, 70);
        const vars = {};
        for (let k = 0; k < 8; k++) {
            const a = (k / 8) * Math.PI * 2 + between(-0.25, 0.25);
            const x = Math.min(W - s, Math.max(s, cx + Math.cos(a) * rx * between(0.75, 1.2)));
            const y = Math.min(H - bottom - 40, Math.max(top + 14, cy + Math.sin(a) * ry * between(0.6, 1.3)));
            [vars[`x${k}`], vars[`y${k}`]] = corner(x, y, s);
        }
        mover('buom', s, 1850, vars, between(16, 24), { tint: i % 3 });
    }

    // Chim sẻ: bay vào từ bên trái, đáp xuống mổ, bay ra bên phải; phần lớn thời gian ở ngoài chuồng
    for (let i = 0, tries = 0; i < (wide ? 2 : 1) && tries < 30; tries++) {
        const s = S.bird;
        const x = W * between(0.2, 0.8);
        const y = between(groundY0, groundY1);
        if (!freeAt(x, y, s)) continue;
        const [x1, y1] = corner(x, y, s);
        const [x0, y0] = corner(-s * 2, y - between(70, 120), s);
        const [x2, y2] = corner(W + s * 2, y - between(80, 140), s);
        mover('chim', s, Math.round(y), { x0, y0, x1, y1, x2, y2 }, between(24, 34), { tint: i, rest: [x1, y1] });
        i++;
    }

    // Gà con: đi qua lại giữa 3 điểm (trái → phải → giữa → trái), dừng mổ thóc ở mỗi điểm
    for (let i = 0, tries = 0; i < 2 && tries < 40; tries++) {
        const s = S.chick;
        const y = between(groundY0 + 10, groundY1);
        const a = W * between(0.08, 0.5);
        const b = a + (wide ? between(110, 200) : between(60, 110));
        const m = (a + b) / 2 + between(-15, 15);
        const ys = [y, y + between(-8, 8), y + between(-8, 8)];
        if (b > W - edge - s || ![a, b, m].every((x, k) => freeAt(x, ys[k], s))) continue;
        const vars = {};
        [a, b, m].forEach((x, k) => ([vars[`x${k}`], vars[`y${k}`]] = corner(x, ys[k], s)));
        mover('ga', s, Math.round(y), vars, between(26, 36));
        i++;
    }

    // Ốc sên: bò rất chậm qua lại sát hàng rào trước
    {
        const s = S.snail;
        const y = H - bottom - 6;
        const L = wide ? 150 : 90;
        for (let x = edge + s; x + L < W - edge - s; x += 16) {
            const r = { x, y: y - s, w: L + s, h: s };
            if (overlap(r, hard)) continue;
            const [x0, y0] = corner(x, y, s);
            const [x1] = corner(x + L, y, s);
            mover('oc', s, Math.round(y), { x0, y0, x1 }, wide ? 140 : 100);
            break;
        }
    }

    return { pond, statics, movers };
}
