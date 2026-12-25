import { decorArt } from './zooDecor';

/**
 * Cảnh quan Vườn thú (25/12/2026, đợt 2; theo ảnh minh hoạ chị Ngọc duyệt). Chỉ để nhìn: không lưu dữ liệu, không bấm được.
 * - Màn rộng (≥ 768px) vẽ trong khung ảo rộng 1200 (cao từ 780), điện thoại trong khung ảo rộng 400 (cao từ 960, xếp dọc:
 *   đồi + luống hoa → quảng trường có đài phun nước → sông + cầu → vườn rau, hồ koi, chuồng bồ câu). Chuồng cao hơn thì
 *   phần giữa giãn ra, các khu dưới cùng bám đáy.
 * - Lớp tĩnh là một chuỗi SVG vẽ một lần mỗi lần bố trí (`base` dưới cùng, `top` = hai cây cầu, nằm trên thuyền giấy).
 *   Phần chuyển động (cánh quạt, xích đu, tia nước, thuyền, cá, koi, đom đóm, cánh đào, mưa) là các ô nhỏ chạy CSS transform.
 * - `walk`: chỗ thú đứng được (cỏ, lối, quảng trường, trên cầu; không xuống nước, luống hoa, nhà, vườn rau, hồ koi),
 *   bên nào của sông, đường qua cầu.
 */

const f1 = (n) => Math.round(n * 10) / 10;
const E = (cx, cy, rx, ry) => `M${f1(cx - rx)} ${f1(cy)}a${f1(rx)} ${f1(ry)} 0 1 0 ${f1(2 * rx)} 0a${f1(rx)} ${f1(ry)} 0 1 0 ${f1(-2 * rx)} 0Z`;
const P = (d, f = 'none', k = 'none', w = 0, o = 1, extra = '') =>
    `<path d="${d}" fill="${f}"${k !== 'none' ? ` stroke="${k}" stroke-width="${w}"` : ''}${o < 1 ? ` opacity="${o}"` : ''}${extra}/>`;
const G = (t, inner) => `<g transform="${t}">${inner}</g>`;
const shapes = (list) => list.map((s) => P(s.d, s.f, s.k, s.w, s.o)).join('');
const svgOf = (vb, inner, fill = false) =>
    `<svg viewBox="${vb}" class="zl-svg"${fill ? ' preserveAspectRatio="none"' : ''} aria-hidden="true" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;
function rng(seed) {
    return () => {
        seed = (seed * 9301 + 49297) % 233280;
        return seed / 233280;
    };
}
function star(cx, cy, R, r = R * 0.45) {
    let d = '';
    for (let i = 0; i < 10; i++) {
        const a = -Math.PI / 2 + (i * Math.PI) / 5;
        const q = i % 2 ? r : R;
        d += `${i ? 'L' : 'M'}${f1(cx + Math.cos(a) * q)} ${f1(cy + Math.sin(a) * q)}`;
    }
    return `${d}Z`;
}

/* ---------- Màu theo buổi ---------- */
function palette(look) {
    const night = look.phase === 'night';
    const sky = night
        ? ['#1E2A4A', '#34406A']
        : look.fest === 'tet'
          ? ['#FFE0C8', '#FFF6EA']
          : look.phase === 'dusk'
            ? ['#F4AE78', '#FCE3C2']
            : look.phase === 'dawn'
              ? ['#F5C2BE', '#FDEBDD']
              : ['#BFE6FA', '#EAF7FD'];
    return night
        ? { night, sky, grass: '#3E6B48', grass2: '#30573A', hill: '#46774F', hillK: '#2F5A3A', bank: '#2E5A3A', w0: '#3B5C86', w1: '#2A4468', stone: '#8C8A86', stoneK: '#6A6862', stoneL: '#77756F', basin: '#7A7872', soil: '#5A4636', soilK: '#3E2E22', picket: '#8A7660', picketK: '#5E4E3E', koiK: '#5E7E9E', window: '#FFE07A' }
        : { night, sky, grass: '#A8DC8C', grass2: '#88C46C', hill: '#B9E59A', hillK: '#86C46A', bank: '#7FC46A', w0: '#8FD3EE', w1: '#5DB6DE', stone: '#E8DFCF', stoneK: '#C9BBA2', stoneL: '#D6C9B0', basin: '#CFC4B2', soil: '#9A6A44', soilK: '#6A4428', picket: '#E9C79A', picketK: '#B88A5A', koiK: '#7FB8D2', window: '#BFE6FA' };
}

/* ---------- Các khu (toạ độ riêng của từng khu, đặt bằng translate + scale) ---------- */
function drawHill(C) {
    return (
        P('M0 250C60 150 170 120 260 150C320 170 360 210 380 262C392 292 352 302 300 304C200 310 80 306 0 302Z', C.hill) +
        P('M0 250C60 150 170 120 260 150C320 170 360 210 380 262', 'none', C.hillK, 2) +
        // Cối xay gió (cánh quạt là lớp chạy riêng), chòi gỗ, khung xích đu (dây + ghế là lớp chạy riêng)
        P('M70 120h30l8 110h-46Z', '#F3E7D3', '#A8876A', 2) +
        P('M64 122l21 -26l21 26Z', '#C8553D', '#8E3524', 2) +
        P('M80 200h12v30h-12Z', '#8A5A3A') +
        P('M190 170h64v50h-64Z', '#D9A066', '#8A5A30', 2) +
        P('M182 172l40 -30l40 30Z', '#B85A3A', '#7A3220', 2) +
        P('M214 190h14v30h-14Z', '#7A4A2A') +
        P('M196 184h12v10h-12Z', C.window, '#8A5A30', 1.2) +
        P('M292 210l10 -46l10 46M330 210l-10 -46l-10 46', 'none', '#8A5A30', 3) +
        P('M298 168h28', 'none', '#8A5A30', 3)
    );
}
const HILL = { blades: [85, 120], swing: [312, 168], win: [202, 189], walls: [[60, 94, 112, 234], [182, 140, 264, 222], [288, 162, 336, 214]], box: [0, 60, 390, 306] };

const BEDS = [
    [50, 40, '#F2556A'],
    [130, 40, '#F7C948'],
    [210, 40, '#9A7AE0'],
    [50, 112, '#FF8AB4'],
    [130, 112, '#FFFFFF'],
    [210, 112, '#FF7A3C'],
];
function drawBeds(C) {
    let o = '';
    BEDS.forEach(([x, y, col], i) => {
        o += P(`M${x - 34} ${y + 22}h68l-6 -38h-56Z`, C.soil, C.soilK, 1.4);
        for (let j = 0; j < 10; j++) {
            const fx = x - 26 + (j % 5) * 13;
            const fy = y - 8 + Math.floor(j / 5) * 16;
            o += P(`M${fx} ${fy + 10}v-8`, 'none', '#4F8A3A', 1.6);
            if (i === 2) o += P(`M${fx} ${fy + 2}v-10`, 'none', col, 3.4);
            else if (i === 0 || i === 3) o += P(`M${fx - 4} ${fy}q0 -7 4 -8q4 1 4 8q-4 3 -8 0Z`, col, '#00000033', 0.8);
            else {
                for (let k = 0; k < 5; k++) o += P(E(fx + Math.cos(k * 1.2566) * 2.6, fy + Math.sin(k * 1.2566) * 2.6, 2.2, 2.2), col, '#00000022', 0.5);
                o += P(E(fx, fy, 1.4, 1.4), '#F2A541');
            }
        }
    });
    for (let x = 0; x <= 270; x += 12) o += P(`M${x} 168v-16l3 -4l3 4v16Z`, '#FFFFFF', '#C9C2B6', 1);
    return o + P('M0 156h276M0 164h276', 'none', '#C9C2B6', 1.6);
}
const BEDS_BOX = [0, 14, 278, 170];

function drawPlaza(C, tet) {
    let o = P(E(0, 0, 150, 78), C.stone, C.stoneK, 2);
    for (let i = 0; i < 16; i++) {
        const a = (i / 16) * Math.PI * 2;
        o += P(`M${f1(Math.cos(a) * 60)} ${f1(Math.sin(a) * 31)}L${f1(Math.cos(a) * 148)} ${f1(Math.sin(a) * 77)}`, 'none', C.stoneL, 1.2);
    }
    o += P(E(0, 0, 62, 30), C.basin, '#9A8E7A', 2) + P(E(0, -4, 54, 24), 'url(#zl-water)');
    o += P('M-12 -4h24v-36h-24Z', '#E9E3D8', '#9A8E7A', 1.6) + P(E(0, -40, 22, 7), '#E9E3D8', '#9A8E7A', 1.6) + P(E(0, -42, 17, 4.6), 'url(#zl-water)');
    [
        [-140, 50],
        [130, 52],
    ].forEach(([x, y]) => (o += P(`M${x - 24} ${y}h48v7h-48Z`, '#B9B2A4', '#7E7868', 1.4) + P(`M${x - 18} ${y + 7}v8M${x + 18} ${y + 7}v8`, 'none', '#7E7868', 4)));
    if (tet) {
        // Lì xì quanh đài phun nước
        [
            [-92, 14],
            [96, -14],
            [-30, 44],
        ].forEach(([x, y]) => (o += P(`M${x - 8} ${y}h16v20h-16Z`, '#D7332B', '#9E1F1A', 1) + P(E(x, y + 10, 3, 3), '#F7C948')));
    }
    return o;
}
const PLAZA = { ring: [150, 78], basin: [0, -2, 68, 36], benches: [[-166, 46, -114, 66], [104, 48, 156, 68]], box: [-152, -80, 152, 80] };

function drawKoi(C) {
    let o = P('M0 54C0 14 70 0 140 8C210 16 250 44 244 84C238 126 170 146 100 142C30 138 0 104 0 54Z', 'url(#zl-water)', C.koiK, 3);
    [
        [80, 14],
        [110, 104],
        [210, 104],
    ].forEach(([x, y]) => (o += P(E(x, y, 9, 6), '#6DB050', '#3F7A2C', 1) + P(E(x + 3, y - 2, 3, 2), '#FFB8CF')));
    [
        [260, 94],
        [286, 108],
        [312, 118],
    ].forEach(([x, y]) => (o += P(E(x, y, 12, 6), '#C9C2B6', '#9A9282', 1.4)));
    return o;
}
const KOI = { pond: [122, 73, 126, 74], fish: [[60, 46, '#FF8A3C', 56], [118, 90, '#FFFFFF', 64], [150, 60, '#F2556A', 46]], stones: [312, 118], box: [-4, -4, 326, 148] };

function drawGarden(C) {
    let o = P('M0 4h200v110h-200Z', C.soil, C.soilK, 2);
    for (let r = 0; r < 4; r++) {
        for (let c = 0; c < 7; c++) {
            const x = 20 + c * 27;
            const y = 24 + r * 26;
            o += r % 2
                ? P(`M${x} ${y + 6}l-5 -10M${x} ${y + 6}l0 -12M${x} ${y + 6}l5 -10`, 'none', '#6DB050', 2.2) + P(E(x, y + 8, 4, 2.6), '#FF8A1E')
                : P(E(x, y + 2, 9, 7), '#7CC46A', '#3F7A2C', 1.2) + P(E(x, y + 2, 4, 3.4), '#B9E59A');
        }
    }
    // Bù nhìn
    return (
        o +
        P('M230 114v-80M206 54h48', 'none', '#8A5A30', 4) +
        P('M212 56h36l-4 34h-28Z', '#4E7AB8', '#2F5288', 1.4) +
        P(E(230, 24, 13, 13), '#F3D9A8', '#A8763E', 1.6) +
        P('M212 18h36l-8 -16h-20Z', '#D9A066', '#8A5A30', 1.6) +
        P('M224 22v3M236 22v3M225 30q5 3 10 0', 'none', '#5A3A22', 1.6) +
        P('M206 54l-8 8M254 54l8 8', 'none', '#D9C27A', 2.4)
    );
}
const GARDEN_BOX = [-2, 0, 266, 118];

function drawCoop() {
    let o = P('M70 194v-130', 'none', '#8A5A30', 6) + P('M70 81h68', 'none', '#8A5A30', 3) + P('M34 34h72v34h-72Z', '#FFF3E0', '#A8763E', 2) + P('M28 36l42 -32l42 32Z', '#4E7AB8', '#2F5288', 2);
    [50, 70, 90].forEach((x) => (o += P(`M${x - 6} 60v-6a6 6 0 0 1 12 0v6Z`, '#5A3A22')));
    [
        [10, 24],
        [126, 74],
    ].forEach(([x, y], i) => {
        const d = i ? -1 : 1;
        o += P(E(x, y, 9, 6.6), '#E9EEF4', '#8A96A6', 1.2) + P(E(x + d * 7, y - 5, 4.4, 4.2), '#E9EEF4', '#8A96A6', 1.2);
        o += P(`M${x + d * 11} ${y - 5}l${d * 3} 1l${-d * 3} 1Z`, '#F29A38') + P(E(x + d * 8, y - 6, 0.8, 0.8), '#3A2B27');
    });
    return o;
}
const COOP_BOX = [0, 0, 140, 196];

/** Cầu gỗ qua sông (đi theo chiều dọc màn hình), hai bên lan can cong. */
function drawBridge(bx, y0, y1, hw) {
    const ym = (y0 + y1) / 2;
    const b = 8;
    let o = P(E(bx, y0, hw + 8, 5), '#D9C39A') + P(E(bx, y1, hw + 8, 5), '#D9C39A');
    o += P(`M${bx - hw} ${y0}Q${bx - hw - b} ${ym} ${bx - hw} ${y1}L${bx + hw} ${y1}Q${bx + hw + b} ${ym} ${bx + hw} ${y0}Z`, '#D9A066', '#8A5A30', 2);
    for (let y = y0 + 6; y < y1 - 3; y += 7) o += P(`M${f1(bx - hw + 2)} ${f1(y)}H${f1(bx + hw - 2)}`, 'none', '#B07C46', 1.2);
    [-1, 1].forEach((d) => {
        const x = bx + d * (hw + 1);
        o += P(`M${x} ${y0 - 9}Q${x + d * (b + 3)} ${ym - 11} ${x} ${y1 - 9}`, 'none', '#7A4A2A', 3);
        for (let i = 0; i <= 4; i++) {
            const t = i / 4;
            const px = x + d * 2 * t * (1 - t) * (b + 1);
            const py = y0 + (y1 - y0) * t;
            o += P(`M${f1(px)} ${f1(py)}v-9`, 'none', '#7A4A2A', 3);
        }
    });
    return o;
}

/* ---------- Bố cục ---------- */
function riverPts(segs, dy) {
    const pts = [];
    let [x0, y0] = segs[0];
    for (const [ax, ay, bx, by, x, y] of segs.slice(1)) {
        for (let i = 0; i <= 24; i++) {
            const t = i / 24;
            const u = 1 - t;
            pts.push([u * u * u * x0 + 3 * u * u * t * ax + 3 * u * t * t * bx + t * t * t * x, u * u * u * y0 + 3 * u * u * t * ay + 3 * u * t * t * by + t * t * t * y + dy]);
        }
        [x0, y0] = [x, y];
    }
    return pts;
}
function yOn(pts, x) {
    for (let i = 1; i < pts.length; i++) {
        if (pts[i][0] >= x) {
            const [ax, ay] = pts[i - 1];
            const [bx, by] = pts[i];
            return bx === ax ? by : ay + ((by - ay) * (x - ax)) / (bx - ax);
        }
    }
    return pts[pts.length - 1][1];
}

/** Khung ảo của cảnh; `vh` cao hơn mức gốc thì phần giữa giãn ra, các khu dưới cùng bám đáy. */
function makePlan(W, vhWant, wide) {
    const vw = wide ? 1200 : 400;
    const base = wide ? 780 : 960;
    const vh = Math.max(base, Math.round(vhWant));
    const ex = vh - base;
    const p = { wide, vw, vh, ex, s: W / vw };
    if (wide) {
        Object.assign(p, {
            fence: 112,
            hill: [0, 0, 1],
            beds: [880, 150, 1],
            plaza: [640, 330 + ex * 0.3, 1],
            koi: [40, 596 + ex, 1],
            garden: [800, 606 + ex, 1],
            coop: [1050, 566 + ex, 1],
            river: { segs: [[0, 520], [160, 490, 300, 560, 460, 535], [620, 510, 760, 470, 920, 500], [1040, 522, 1120, 500, 1200, 488]], dy: ex * 0.6, hw: 46, ww: 37 },
            bridgeX: [300, 880],
            deck: 26,
            lanterns: [[430, 420, 0.3], [500, 440, 0.3], [780, 430, 0.3], [850, 410, 0.3], [420, 616, 0.8], [560, 626, 0.8], [700, 616, 0.8]],
            lk: 1,
            decor: [['cay', 452, 160, 1.7, 0, 0], ['cay', 818, 150, 1.6, 2, 0], ['huongduong', 404, 298, 1.2, 0, 0.3], ['huongduong', 852, 372, 1.1, 0, 0.3], ['nam', 300, 466, 1, 0, 0.6], ['buihoa', 560, 468, 1.4, 0, 0.6], ['buihoa', 740, 462, 1.4, 2, 0.6], ['co', 120, 330, 1, 0, 0.3], ['co', 1010, 432, 1, 0, 0.3], ['huongduong', 760, 748, 1.1, 0, 1], ['buihoa', 420, 760, 1.2, 1, 1], ['co', 600, 750, 1, 0, 1]],
            sun: [1090, 50, 30],
            clouds: [[180, 40], [520, 30], [800, 56]],
            banner: [490, 4, 300, 36, 19],
            string: { d: 'M0 50Q150 80 300 50Q450 80 600 50Q750 80 900 50Q1050 80 1200 50', xs: [75, 225, 375, 525, 675, 825, 975, 1125], y: 50, dip: 30, period: 300 },
            fly: [[1010, 230, 110, 46], [640, 250, 130, 50], [190, 210, 90, 40]],
            jump: 1010,
        });
    } else {
        Object.assign(p, {
            fence: 92,
            hill: [-6, 36, 0.62],
            beds: [244, 112, 0.54],
            plaza: [200, 330 + ex * 0.3, 0.78],
            koi: [4, vh - 190, 0.6],
            garden: [212, vh - 262, 0.66],
            coop: [318, vh - 152, 0.58],
            river: { segs: [[0, 516], [90, 496, 150, 550, 220, 532], [290, 514, 340, 504, 400, 512]], dy: ex * 0.6, hw: 40, ww: 32 },
            bridgeX: [208],
            deck: 22,
            lanterns: [[40, 330, 0.3], [362, 336, 0.3], [70, 620, 0.8], [330, 626, 0.8]],
            lk: 0.8,
            decor: [['huongduong', 26, 262, 1, 0, 0.3], ['buihoa', 376, 250, 1, 2, 0.3], ['nam', 40, 470, 0.9, 0, 0.6], ['co', 360, 468, 0.9, 0, 0.6], ['huongduong', 380, 650, 0.95, 0, 0.8], ['buihoa', 120, 652, 1, 1, 0.8], ['co', 250, 720, 0.9, 0, 1]],
            sun: [352, 38, 22],
            clouds: [[60, 30], [200, 44]],
            banner: [80, 6, 240, 30, 16],
            string: { d: 'M0 42Q100 64 200 42Q300 64 400 42', xs: [50, 150, 250, 350], y: 42, dip: 22, period: 200 },
            fly: [[318, 150, 60, 34], [200, 300, 80, 36]],
            jump: 96,
        });
    }
    p.river.pts = riverPts(p.river.segs, p.river.dy);
    p.lanterns = p.lanterns.map(([x, y, f]) => [x, y + ex * f]);
    p.decor = p.decor.map(([kind, x, y, k, tint, f]) => ({ kind, x, y: y + ex * f, k, tint }));
    p.bridges = p.bridgeX.map((x) => {
        const cy = yOn(p.river.pts, x);
        return { x, y0: cy - p.river.hw - 10, y1: cy + p.river.hw + 10 };
    });
    // Vật cản (khung ảo): `walk` chặn chân thú, mọi vật cản đều chặn đồ chơi, ổ trứng, trang trí
    const at = ([mx, my, k], [x0, y0, x1, y1]) => [mx + x0 * k, my + y0 * k, mx + x1 * k, my + y1 * k];
    const pz = p.plaza;
    p.blocks = [
        ...HILL.walls.map((r) => ({ r: at(p.hill, r), walk: true })),
        { r: at(p.beds, BEDS_BOX), walk: true },
        { e: [pz[0] + PLAZA.basin[0] * pz[2], pz[1] + PLAZA.basin[1] * pz[2], PLAZA.basin[2] * pz[2], PLAZA.basin[3] * pz[2]], walk: true },
        ...PLAZA.benches.map((r) => ({ r: at(pz, r), walk: true })),
        { e: [pz[0], pz[1], PLAZA.ring[0] * pz[2] + 4, PLAZA.ring[1] * pz[2] + 4] }, // không đặt đồ chơi trên quảng trường
        { e: [p.koi[0] + KOI.pond[0] * p.koi[2], p.koi[1] + KOI.pond[1] * p.koi[2], KOI.pond[2] * p.koi[2], KOI.pond[3] * p.koi[2]], walk: true },
        { r: at(p.koi, KOI.box) },
        { r: at(p.garden, GARDEN_BOX), walk: true },
        { r: at(p.coop, COOP_BOX), walk: true },
        { r: at(p.hill, HILL.box) },
        ...p.bridges.map((b) => ({ r: [b.x - p.deck - 14, b.y0 - 12, b.x + p.deck + 14, b.y1 + 6] })),
        ...p.lanterns.map(([x, y]) => ({ r: [x - 10 * p.lk, y - 56 * p.lk, x + 10 * p.lk, y + 2] })),
    ];
    return p;
}

const inRect = (x, y, [x0, y0, x1, y1], m = 0) => x > x0 - m && x < x1 + m && y > y0 - m && y < y1 + m;
const inEll = (x, y, [cx, cy, rx, ry], m = 0) => ((x - cx) / (rx + m)) ** 2 + ((y - cy) / (ry + m)) ** 2 < 1;
const rectHitsEll = (x0, y0, x1, y1, e) => inEll(Math.min(Math.max(e[0], x0), x1), Math.min(Math.max(e[1], y0), y1), e);

/** Vị trí đồ chơi / ổ trứng (px): chỗ trống gần điểm mong muốn nhất; không có chỗ thì trả null (chuồng phải cao thêm). */
function placeItems(p, items, W, H) {
    const s = p.s;
    const top = p.fence * s + 4;
    const placed = {};
    const taken = [];
    for (const it of items) {
        const [ax, ay] = it.anchor;
        let best = null;
        let bestD = Infinity;
        const yMin = Math.max(top, it.minY ?? 0);
        for (let y = yMin; y + it.h <= H - 4; y += 8) {
            for (let x = 8; x + it.w <= W - 8; x += 8) {
                const d = Math.hypot(x + it.w / 2 - ax * W, (y + it.h - ay * H) * 1.2);
                if (d >= bestD || !freeRect(p, x, y, it.w, it.h, taken)) continue;
                best = { x, y, w: it.w, h: it.h };
                bestD = d;
            }
        }
        if (!best) return null;
        placed[it.key] = best;
        taken.push([best.x - 10, best.y - 10, best.x + best.w + 10, best.y + best.h + 10]);
    }
    return placed;
}
/** Hình chữ nhật (px) không đè vật cản, sông, món đã đặt. */
function freeRect(p, x, y, w, h, taken = [], m = 6) {
    const s = p.s;
    const [x0, y0, x1, y1] = [(x - m) / s, (y - m) / s, (x + w + m) / s, (y + h + m) / s];
    if (taken.some((r) => x - m < r[2] && x + w + m > r[0] && y - m < r[3] && y + h + m > r[1])) return false;
    for (const b of p.blocks) {
        if (b.r ? x0 < b.r[2] && x1 > b.r[0] && y0 < b.r[3] && y1 > b.r[1] : rectHitsEll(x0, y0, x1, y1, b.e)) return false;
    }
    const hw = p.river.hw + 6;
    for (let vx = x0; vx <= x1 + 0.1; vx += Math.min(12, x1 - x0 + 0.1)) {
        const ry = yOn(p.river.pts, vx);
        if (y0 < ry + hw && y1 > ry - hw) return false;
    }
    return true;
}

/* ---------- Lớp tĩnh (SVG) ---------- */
function staticLayers(p, look, placed) {
    const C = palette(look);
    const R = rng(42);
    const { vw, vh, fence } = p;
    const night = C.night;
    let o = `<defs><linearGradient id="zl-sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${C.sky[0]}"/><stop offset="1" stop-color="${C.sky[1]}"/></linearGradient>`;
    o += `<linearGradient id="zl-water" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${C.w0}"/><stop offset="1" stop-color="${C.w1}"/></linearGradient></defs>`;
    // Trời
    o += `<rect width="${vw}" height="${fence}" fill="url(#zl-sky)"/>`;
    const [sx, sy, sr] = p.sun;
    if (night) {
        for (let i = 0; i < (p.wide ? 40 : 16); i++) o += P(E(R() * vw, R() * (fence - 24), 1.2, 1.2), '#FFFFFF', 'none', 0, 0.5 + R() * 0.5);
        if (look.fest === 'trungthu') o += P(E(sx - sr * 2, sy + 4, sr * 1.8, sr * 1.8), '#FFF0B8') + P(E(sx - sr * 2.4, sy, sr * 0.4, sr * 0.3), '#F2DE96', 'none', 0, 0.7);
        else o += P(E(sx, sy, sr * 0.9, sr * 0.9), '#FFF4C8') + P(E(sx + sr * 0.4, sy - sr * 0.27, sr * 0.8, sr * 0.8), C.sky[0]);
    } else {
        o += P(E(sx, sy, sr, sr), look.fest === 'tet' ? '#FFC24A' : look.phase === 'dusk' ? '#FF9F5A' : '#FFE07A', 'none', 0, 0.95);
        if (look.fest === 'trungthu') o += P(E(sx - sr * 3.2, sy + 2, sr * 1.3, sr * 1.3), '#FFF6D8', 'none', 0, 0.75);
        p.clouds.forEach(([x, y]) => (o += P(`M${x} ${y}a18 14 0 0 1 32 -6a16 12 0 0 1 28 8a12 10 0 0 1 -4 18h-52a12 10 0 0 1 -4 -20Z`, '#FFFFFF', 'none', 0, 0.9)));
    }
    // Cầu vồng sau cơn mưa (ngày có mưa, ban ngày): mọc sau hàng rào, hiện ~10 giây mỗi 2 phút
    if (look.rain && !night) {
        const cx = vw * 0.3;
        const cy = fence + 2;
        const R0 = fence - 12;
        const arcs = ['#F26B6B', '#F6A04D', '#F7D25C', '#7CC46A', '#6FA8DC', '#9A7AE0'].map((c, i) => {
            const r = R0 - i * 5;
            return P(`M${f1(cx - r)} ${cy}A${f1(r)} ${f1(r)} 0 0 1 ${f1(cx + r)} ${cy}`, 'none', c, 5.4, 0.8);
        });
        o += `<g class="zl-bow" style="animation-delay:${look.rainDelay ?? 0}s">${arcs.join('')}</g>`;
    }
    // Cỏ, hàng rào sau
    o += `<rect y="${fence - 16}" width="${vw}" height="${vh - fence + 16}" fill="${C.grass}"/>`;
    o += P(E(vw * 0.25, fence + 150, vw * 0.2, 60), '#FFFFFF', 'none', 0, 0.07) + P(E(vw * 0.72, vh * 0.7, vw * 0.22, 70), '#FFFFFF', 'none', 0, 0.06);
    for (let i = 0; i < (p.wide ? 80 : 40); i++) {
        const x = f1(R() * vw);
        const y = f1(fence + 8 + R() * (vh - fence - 12));
        o += P(`M${x} ${y}l2 -6l2 6M${f1(x + 5)} ${y}l1.6 -5l1.6 5`, 'none', C.grass2, 1.4, 0.8);
    }
    for (let x = 0; x < vw; x += 14) o += P(`M${x + 2} ${fence}v-18l4 -4l4 4v18Z`, C.picket, C.picketK, 1);
    o += P(`M0 ${fence - 12}H${vw}M0 ${fence - 4}H${vw}`, 'none', C.picketK, 2);
    // Các khu
    const put = ([x, y, k], inner) => G(`translate(${f1(x)} ${f1(y)}) scale(${k})`, inner);
    o += put(p.hill, drawHill(C));
    o += put(p.beds, drawBeds(C));
    o += put(p.plaza, drawPlaza(C, look.fest === 'tet'));
    const rd = `M${p.river.pts.map(([x, y]) => `${f1(x)} ${f1(y)}`).join('L')}`;
    o += P(rd, 'none', C.bank, p.river.hw * 2) + P(rd, 'none', 'url(#zl-water)', p.river.ww * 2) + P(rd, 'none', '#FFFFFF', 2, 0.35, ' stroke-dasharray="10 26"');
    o += put(p.koi, drawKoi(C));
    o += put(p.garden, drawGarden(C));
    o += put(p.coop, drawCoop());
    // Trang trí đứng yên: bỏ món đè đồ chơi / ổ trứng
    const s = p.s;
    const hits = (x0, y0, x1, y1) => Object.values(placed).some((r) => x0 * s < r.x + r.w + 6 && x1 * s > r.x - 6 && y0 * s < r.y + r.h + 6 && y1 * s > r.y - 6);
    const decor = p.decor.filter((d) => !hits(d.x - 18 * d.k, d.y - 36 * d.k, d.x + 18 * d.k, d.y));
    decor.sort((a, b) => a.y - b.y).forEach((d) => (o += G(`translate(${f1(d.x - 20 * d.k)} ${f1(d.y - 38 * d.k)}) scale(${d.k})`, shapes(decorArt(d.kind, { tint: d.tint })))));
    // Đèn lồng dọc lối đi (Tết: đỏ, Trung thu: đèn ông sao)
    p.lanterns.forEach(([x, y], i) => {
        if (hits(x - 10 * p.lk, y - 56 * p.lk, x + 10 * p.lk, y)) return;
        let g = P('M0 0v-36', 'none', '#4A3A2A', 3) + P('M-8 -36h16', 'none', '#4A3A2A', 3);
        if (look.fest === 'trungthu') g += P('M0 -36v4', 'none', '#8A5A30', 1.4) + P(star(0, -44, 11), i % 2 ? '#F7C948' : '#E8303A', i % 2 ? '#B8862A' : '#9E1424', 1.4) + P('M0 -33v8', 'none', '#F2C14E', 1.6);
        else {
            const tet = look.fest === 'tet';
            g += P(E(0, -44, 7, 9), tet ? '#E8303A' : night ? '#FFD45C' : '#F6C177', tet ? '#9E1424' : '#B8822A', 1.4) + P('M0 -53v-3M0 -35v4', 'none', tet ? '#F2C14E' : '#8A5A30', 1.4);
        }
        o += G(`translate(${x} ${f1(y)}) scale(${p.lk})`, g);
    });
    // Tết: dây đèn lồng đỏ trên trời, băng chữ
    if (look.fest === 'tet') {
        const st = p.string;
        o += P(st.d, 'none', '#B8243C', 1.6);
        st.xs.forEach((x) => {
            const t = (x % st.period) / st.period;
            const y = st.y + st.dip * 2 * t * (1 - t);
            o += P(`M${x} ${f1(y)}v6`, 'none', '#B8243C', 1.2) + P(E(x, y + 16, 9, 11), '#E8303A', '#9E1424', 1.4) + P(`M${x - 9} ${f1(y + 16)}h18`, 'none', '#F2C14E', 1) + P(`M${x} ${f1(y + 27)}v8`, 'none', '#F2C14E', 1.6);
        });
        const [bx, by, bw, bh, fs] = p.banner;
        o += P(`M${bx} ${by}h${bw}v${bh}h-${bw}Z`, '#C8261F', '#F2C14E', 2.4);
        o += `<text x="${bx + bw / 2}" y="${by + bh / 2 + fs * 0.36}" text-anchor="middle" font-size="${fs}" font-weight="700" fill="#F7D25C">Chúc Mừng Năm Mới</text>`;
    }
    // Lớp trên: hai cây cầu (thuyền giấy đi bên dưới)
    const top = p.bridges.map((b) => drawBridge(b.x, b.y0, b.y1, p.deck)).join('');
    const vb = `0 0 ${vw} ${vh}`;
    return { base: svgOf(vb, o, true), top: svgOf(vb, top, true) };
}

/* ---------- Lớp chạy (CSS) ---------- */
function overlays(p, look, placed, W, H, walk) {
    const s = p.s;
    const R = rng(77);
    const px = (n) => `${Math.round(n)}px`;
    const night = look.phase === 'night';
    const out = [];
    /** Một ô ở (x, y) px cỡ w × h, `cls` chọn keyframes trong zoo.css, `vars` biến CSS, `svg` hình bên trong. */
    const add = (cls, x, y, w, h, svg, { z = 1, vars = {}, dur, delay, origin } = {}) => {
        const style = { left: px(x), top: px(y), width: px(w), height: px(h), zIndex: z };
        if (origin) style.transformOrigin = origin;
        if (dur) style.animationDuration = `${dur.toFixed(1)}s`;
        if (delay != null) style.animationDelay = `${delay.toFixed(1)}s`;
        Object.entries(vars).forEach(([k, v]) => (style[`--${k}`] = typeof v === 'number' ? px(v) : v));
        out.push({ cls, style, svg });
    };
    const mod = ([mx, my, k], [lx, ly]) => [(mx + lx * k) * s, (my + ly * k) * s, k * s];

    // Cánh quạt cối xay gió, xích đu
    {
        const [x, y, k] = mod(p.hill, HILL.blades);
        const r = 62 * k;
        const blades = [20, 110, 200, 290].map((a) => G(`rotate(${a})`, P('M0 0L58 0', 'none', '#8A6246', 3) + P('M15 -4h40v9h-40Z', '#FFFFFF', '#B9A98E', 1.2, 0.95))).join('') + P(E(0, 0, 5, 5), '#6A4A35');
        add('zl-mill', x - r, y - r, r * 2, r * 2, svgOf('-62 -62 124 124', blades));
        const [sx, sy, sk] = mod(p.hill, HILL.swing);
        add('zl-swing', sx - 14 * sk, sy - 2 * sk, 28 * sk, 34 * sk, svgOf('-14 -2 28 34', P('M-6 0v26M6 0v26', 'none', '#B9A98E', 1.2) + P('M-10 26h20v4h-20Z', '#C8553D')), { origin: '50% 6%' });
    }
    // Tia nước đài phun (nhấp nhô), giọt nước rơi
    {
        const [x, y, k] = mod(p.plaza, [0, -44]);
        const jet =
            P('M0 64C0 28 -4 14 0 4C4 14 0 28 0 64Z', '#CDEFFC', '#8FD3EE', 1) +
            [-1, 1].map((d) => P(`M0 14Q${30 * d} 0 ${44 * d} 62`, 'none', '#BDE8FA', 3, 0.9) + P(`M0 24Q${18 * d} 18 ${26 * d} 66`, 'none', '#DDF4FD', 2.4, 0.9)).join('');
        add('zl-jet', x - 50 * k, y - 64 * k, 100 * k, 68 * k, svgOf('-50 0 100 68', jet), { origin: '50% 100%' });
        const drops = [-30, -12, 8, 28, 40].map((dx, i) => P(E(dx, 40 + (i % 2) * 10, 1.8, 2.2), '#FFFFFF', 'none', 0, 0.9)).join('');
        add('zl-drops', x - 50 * k, y - 64 * k, 100 * k, 68 * k, svgOf('-50 0 100 68', drops));
    }
    // Koi bơi qua lại trong hồ
    KOI.fish.forEach(([lx, ly, col, d], i) => {
        const [x, y, k] = mod(p.koi, [lx, ly]);
        const fish = P('M-14 0C-6 -7 8 -6 14 0C8 6 -6 7 -14 0Z', col, '#00000033', 1) + P('M12 0l8 -6v12Z', col, '#00000033', 1) + (col === '#FFFFFF' ? P(E(-2, -1, 4, 2.6), '#F2556A') : '');
        add('zl-koi', x - 20 * k, y - 8 * k, 40 * k, 16 * k, svgOf('-20 -8 40 16', fish), { vars: { d: d * k }, dur: 10 + i * 3.4, delay: -i * 4.1 });
    });
    // Thuyền giấy trôi dọc sông (đi dưới cầu), cá thỉnh thoảng nhảy lên
    {
        const bw = 30 * s;
        const vars = {};
        for (let i = 0; i < 8; i++) {
            const vx = -40 + ((p.vw + 80) * i) / 7;
            vars[`x${i}`] = vx * s - bw / 2;
            vars[`y${i}`] = (yOn(p.river.pts, Math.min(p.vw, Math.max(0, vx))) - 14) * s;
        }
        const boat = P('M2 14l26 0l-6 8h-14Z', '#FFFFFF', '#9AB6C8', 1.2) + P('M15 14v-14l10 12Z', '#FFF3E0', '#9AB6C8', 1);
        add('zl-boat', 0, 0, bw, 24 * s, svgOf('0 -2 30 26', boat), { vars, dur: p.wide ? 80 : 55, delay: -R() * 40 });
        const jx = p.jump * s;
        const jy = yOn(p.river.pts, p.jump) * s;
        const fish = G('rotate(-30 20 20)', shapes(decorArt('ca', { tint: 0 })));
        const jd = -R() * 11; // cá nhảy và vòng nước cùng nhịp
        add('zl-jump', jx - 16 * s, jy - 30 * s, 32 * s, 32 * s, svgOf('0 0 40 40', fish), { dur: 11, delay: jd });
        add('zl-splash', jx - 20 * s, jy - 6 * s, 40 * s, 12 * s, svgOf('-20 -6 40 12', P(E(0, 0, 16, 4), 'none', '#FFFFFF', 1.6, 0.8)), { dur: 11, delay: jd });
    }
    // Ban đêm: quầng đèn lồng, đom đóm; trên lớp ám tối
    if (night) {
        p.lanterns.forEach(([lx, ly]) => {
            const g = 70 * s * p.lk;
            add('zl-glow', lx * s - g / 2, (ly - 44 * p.lk) * s - g / 2, g, g, '', { z: 1960, dur: 3 + R() * 2, delay: -R() * 3 });
        });
        for (let i = 0; i < (p.wide ? 12 : 7); i++) {
            const x = 20 + R() * (W - 40);
            const y = p.fence * s + 30 + R() * (H - p.fence * s - 50);
            const vars = {};
            for (let k = 0; k < 4; k++) [vars[`x${k}`], vars[`y${k}`]] = [x + (R() - 0.5) * 60, y + (R() - 0.5) * 40];
            add('zl-firefly', 0, 0, 14, 14, '', { z: 1960, vars, dur: 9 + R() * 7, delay: -R() * 9 });
        }
        const [wx, wy, wk] = mod(p.hill, HILL.win);
        add('zl-glow is-win', wx - 22 * wk, wy - 22 * wk, 44 * wk, 44 * wk, '', { z: 1960 });
    }
    // Tết: cánh đào rơi
    if (look.fest === 'tet') {
        for (let i = 0; i < (p.wide ? 12 : 7); i++) {
            const x = R() * W;
            const petal = P('M0 5q5 -6 10 0q-5 6 -10 0Z', '#F7A6BC', '#D9668A', 0.6);
            add('zl-petal', x, 0, 12, 10, svgOf('0 0 10 10', petal), { z: 1965, vars: { fx: (R() - 0.5) * 120, fy: H - 10, gy: p.fence * s + R() * (H - p.fence * s - 20) }, dur: 10 + R() * 8, delay: -R() * 16 });
        }
    }
    // Mưa nhẹ ~20 giây rồi cầu vồng ~10 giây (lớp tĩnh), lặp mỗi 2 phút (chỉ ngày có mưa)
    if (look.rain) add('zl-rain', 0, 0, W, H, '', { z: 1970, delay: look.rainDelay ?? 0 }); // cầu vồng vẽ ở lớp tĩnh (trên trời)
    return out;
}

/* ---------- Thú nhỏ trang trí (ban ngày) ---------- */
function decorMovers(p, look, placed, W, H, walk) {
    if (look.phase === 'night') return [];
    const s = p.s;
    const R = rng(2512);
    const between = (a, b) => a + R() * (b - a);
    const px = (n) => `${Math.round(n)}px`;
    const S = p.wide ? { chick: 32, bird: 30, fly: 28, snail: 28 } : { chick: 26, bird: 24, fly: 22, snail: 22 };
    const free = (x, y, sz) => !walk.blocked(x, y) && !Object.values(placed).some((r) => x + sz / 2 > r.x - 4 && x - sz / 2 < r.x + r.w + 4 && y > r.y - 4 && y - sz < r.y + r.h + 4);
    const corner = (x, y, sz) => [px(x - sz / 2), px(y - sz)];
    const movers = [];
    const mover = (kind, sz, vars, dur, extra = {}) => {
        const style = { zIndex: 3, animationDuration: `${dur.toFixed(1)}s`, animationDelay: `${(-R() * dur).toFixed(1)}s` };
        Object.entries(vars).forEach(([k, v]) => (style[`--${k}`] = v));
        const [rx, ry] = extra.rest ?? [vars.x0, vars.y0];
        style.transform = `translate(${rx}, ${ry})`; // giảm chuyển động: đứng yên ở điểm này
        movers.push({ kind, s: sz, tint: extra.tint ?? 0, style, inner: { animationDuration: style.animationDuration, animationDelay: style.animationDelay } });
    };
    // Bướm lượn quanh luống hoa, đài phun nước, đồi
    p.fly.forEach(([cx, cy, rx, ry], i) => {
        const sz = S.fly;
        const vars = {};
        for (let k = 0; k < 8; k++) {
            const a = (k / 8) * Math.PI * 2 + between(-0.25, 0.25);
            const x = Math.min(W - sz, Math.max(sz, (cx + Math.cos(a) * rx * between(0.75, 1.15)) * s));
            const y = Math.min(H - 20, Math.max(p.fence * s - 10, (cy + p.ex * (i === 1 ? 0.3 : 0) + Math.sin(a) * ry * between(0.6, 1.3)) * s));
            [vars[`x${k}`], vars[`y${k}`]] = corner(x, y, sz);
        }
        mover('buom', sz, vars, between(16, 24), { tint: i % 3 });
    });
    // Chim sẻ bay vào đáp xuống bãi cỏ, mổ, bay đi
    for (let i = 0, tries = 0; i < (p.wide ? 2 : 1) && tries < 60; tries++) {
        const sz = S.bird;
        const x = W * between(0.15, 0.85);
        const y = between(p.fence * s + 60, H - 20);
        if (!free(x, y, sz)) continue;
        const [x1, y1] = corner(x, y, sz);
        const [x0, y0] = corner(-sz * 2, y - between(70, 120), sz);
        const [x2, y2] = corner(W + sz * 2, y - between(80, 140), sz);
        mover('chim', sz, { x0, y0, x1, y1, x2, y2 }, between(24, 34), { tint: i, rest: [x1, y1] });
        i++;
    }
    // Gà con đi lại trước vườn rau
    {
        const [gx, gy, gk] = p.garden;
        for (let i = 0, tries = 0; i < (p.wide ? 2 : 1) && tries < 40; tries++) {
            const sz = S.chick;
            const y = (gy + 124 * gk) * s + between(10, 30);
            const a = (gx + between(0, 60) * gk) * s;
            const b = a + between(70, 130) * gk * s;
            const m = (a + b) / 2 + between(-10, 10);
            const ys = [y, y + between(-6, 6), y + between(-6, 6)];
            if (b > W - sz || ys[0] > H - 6 || ![a, b, m].every((x, k) => free(x, ys[k], sz))) continue;
            const vars = {};
            [a, b, m].forEach((x, k) => ([vars[`x${k}`], vars[`y${k}`]] = corner(x, ys[k], sz)));
            mover('ga', sz, vars, between(26, 36));
            i++;
        }
    }
    // Ốc sên bò chậm cạnh đá bước của hồ koi (màn rộng)
    if (p.wide) {
        const [kx, ky, kk] = p.koi;
        const sz = S.snail;
        const x0 = (kx + KOI.stones[0] * kk + 24) * s;
        const y = (ky + KOI.stones[1] * kk + 22) * s;
        if (y < H - 4 && free(x0, y, sz) && free(x0 + 70 * s, y, sz)) {
            const [a, b] = corner(x0, y, sz);
            const [c] = corner(x0 + 70 * s, y, sz);
            mover('oc', sz, { x0: a, y0: b, x1: c }, 140);
        }
    }
    return movers;
}

/* ---------- Đi lại ---------- */
function walker(p, W, H) {
    const s = p.s;
    const hw = p.river.hw;
    const riverY = (x) => yOn(p.river.pts, x / s) * s;
    const onBridge = (x) => p.bridges.find((b) => Math.abs(x / s - b.x) < p.deck - 6);
    const blocks = p.blocks.filter((b) => b.walk);
    const top = p.fence * s + 4;
    /** Chân thú ở (x, y) px có bị chặn không. */
    function blocked(x, y) {
        if (x < 4 || x > W - 4 || y < top || y > H - 2) return true;
        const vx = x / s;
        const vy = y / s;
        if (Math.abs(vy - yOn(p.river.pts, vx)) < hw + 6 && !onBridge(x)) return true;
        return blocks.some((b) => (b.r ? inRect(vx, vy, b.r, 4) : inEll(vx, vy, b.e, 4)));
    }
    const side = (x, y) => (y < riverY(x) ? 0 : 1);
    /** Đoạn thẳng a → b không đi qua chỗ bị chặn (đang đứng ở chỗ bị chặn thì được bước ra). */
    function clear(ax, ay, bx, by) {
        const n = Math.max(1, Math.ceil(Math.hypot(bx - ax, by - ay) / 10));
        let out = !blocked(ax, ay);
        for (let i = 1; i <= n; i++) {
            const hit = blocked(ax + ((bx - ax) * i) / n, ay + ((by - ay) * i) / n);
            if (hit && out) return false;
            out ||= !hit;
        }
        return true;
    }
    // Điểm trung gian để vòng qua luống hoa, nhà, bồn nước (mỗi ~40px một điểm đứng được)
    let grid = null;
    const gridPts = () => {
        if (grid) return grid;
        grid = [];
        for (let y = top + 20; y < H - 6; y += 40) for (let x = 20; x < W - 6; x += 40) if (!blocked(x, y)) grid.push({ x, y });
        return grid;
    };
    /** Một chặng a → b: [b] nếu đi thẳng được; `detour` thì thử vòng qua một điểm; không được: null. */
    function leg(ax, ay, bx, by, detour) {
        if (clear(ax, ay, bx, by)) return [{ x: bx, y: by }];
        if (!detour) return null;
        const sd = side(bx, by);
        const pts = gridPts()
            .filter((q) => side(q.x, q.y) === sd)
            .map((q) => ({ q, d: Math.hypot(q.x - ax, q.y - ay) + Math.hypot(bx - q.x, by - q.y) }))
            .sort((u, v) => u.d - v.d);
        for (const { q } of pts.slice(0, 80)) if (clear(ax, ay, q.x, q.y) && clear(q.x, q.y, bx, by)) return [q, { x: bx, y: by }];
        return null;
    }
    /**
     * Đường đi từ a tới b (px), danh sách điểm cần qua (điểm cuối là b): cùng bên sông thì đi thẳng, qua sông thì
     * [đầu cầu bên này, đầu cầu bên kia, b]. `detour` (gọi ra chơi) thì được vòng qua vật cản. Không đi được: null.
     */
    function route(ax, ay, bx, by, detour = false) {
        if (blocked(bx, by)) return null;
        if (side(ax, ay) === side(bx, by)) return leg(ax, ay, bx, by, detour);
        const down = side(ax, ay) === 0;
        const list = [...p.bridges].sort((u, v) => Math.abs(u.x * s - ax) + Math.abs(u.x * s - bx) - (Math.abs(v.x * s - ax) + Math.abs(v.x * s - bx)));
        for (const b of list) {
            const x = b.x * s;
            const near = { x, y: (down ? b.y0 - 6 : b.y1 + 6) * s };
            const far = { x, y: (down ? b.y1 + 6 : b.y0 - 6) * s };
            if (blocked(near.x, near.y) || blocked(far.x, far.y)) continue;
            const one = leg(ax, ay, near.x, near.y, detour);
            const two = one && leg(far.x, far.y, bx, by, detour);
            if (two) return [...one, far, ...two];
        }
        return null;
    }
    /** Một điểm quanh đài phun nước (thú hay tụ lại đây). */
    function nearFountain(rnd) {
        const [cx, cy, k] = p.plaza;
        const a = rnd() * Math.PI * 2;
        const r = 0.62 + rnd() * 0.3;
        return { x: (cx + Math.cos(a) * PLAZA.ring[0] * k * r) * s, y: (cy + Math.sin(a) * PLAZA.ring[1] * k * r) * s };
    }
    return { top, blocked, side, route, nearFountain };
}

/**
 * Dựng cảnh cho chuồng rộng W px, cao ít nhất minH px. `items`: đồ chơi + ổ trứng cần chỗ ({ key, w, h, minY }, px).
 * Không đủ chỗ thì chuồng cao thêm. Trả về chiều cao, vị trí các món, lớp tĩnh, lớp chạy, thú nhỏ và hàm đi lại.
 */
export function buildLand({ W, minH, wide, items, look }) {
    const vw = wide ? 1200 : 400;
    const anchors = wide
        ? { slide: [0.4, 0], water: [0.08, 0.5], food: [0.86, 0.56], ball: [0.44, 0.86], nest: [0.56, 0.97] }
        : { slide: [0.82, 0.5], water: [0.1, 0.5], food: [0.86, 0.66], ball: [0.4, 0.68], nest: [0.5, 0.97] };
    let vh = (minH * vw) / W;
    for (let tries = 0; tries < 16; tries++) {
        const p = makePlan(W, vh, wide);
        const H = Math.round(p.vh * p.s);
        const placed = placeItems(
            p,
            items.map((it) => ({ ...it, anchor: anchors[it.key] ?? [0.5, 0.5] })),
            W,
            H,
        );
        if (placed) {
            const walk = walker(p, W, H);
            const { base, top } = staticLayers(p, look, placed);
            return { H, plan: p, placed, base, top, walk, overlays: overlays(p, look, placed, W, H, walk), movers: decorMovers(p, look, placed, W, H, walk) };
        }
        vh = p.vh + (wide ? 50 : 70);
    }
    // Không xếp được (rất hiếm): bỏ đồ chơi, giữ ổ trứng ở giữa
    const p = makePlan(W, vh, wide);
    const H = Math.round(p.vh * p.s);
    const walk = walker(p, W, H);
    const nest = items.find((it) => it.key === 'nest');
    const placed = nest ? { nest: { x: (W - nest.w) / 2, y: H - nest.h - 8, w: nest.w, h: nest.h } } : {};
    const { base, top } = staticLayers(p, look, placed);
    return { H, plan: p, placed, base, top, walk, overlays: overlays(p, look, placed, W, H, walk), movers: decorMovers(p, look, placed, W, H, walk) };
}
