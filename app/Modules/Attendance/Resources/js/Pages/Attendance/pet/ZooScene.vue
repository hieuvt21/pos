<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import PetArt from './PetArt.vue';
import TreeArt from './TreeArt.vue';
import ZooDecor from './ZooDecor.vue';
import ZooInfo from './ZooInfo.vue';
import ZooToy from './ZooToy.vue';
import { placeDecor } from './zooDecorLayout';
import './zoo.css';

/**
 * Cảnh Vườn thú (17/12/2026, đợt 13): một chuồng chung, hàng rào gỗ, nền cỏ, lối đi đất. Mọi người nuôi cùng linh vật của tháng,
 *   hoặc mỗi người một loài khi cài đặt "Nhân viên tự chọn".
 * - Dải trên cùng (sau hàng rào): chậu cây may mắn của mọi người, nhãn tên ngắn trên mỗi chậu. Trước năm có cây: biển gỗ.
 * - Trứng nằm trong ổ rơm ở góc chuồng (thỉnh thoảng lắc). Thú khỏe / mệt đi lại (mệt đi chậm bằng nửa), ốm ngồi run, ngủ (ngày tiệm nghỉ)
 *   nằm yên có "Zzz", chết thì hồn bay chậm ở phần trên chuồng. Nhãn tên ngắn trên đầu (không lật theo hướng đi), thú của mình nhãn xanh,
 *   viền nhãn theo màu khung. Hai nhãn gần nhau thì nhãn con phía sau nâng lên (so le).
 * - Đồ chơi (quyết định #103): cầu trượt góc trên phải, máng nước góc trên trái, máng ăn góc dưới phải, quả bóng ở giữa. Thú khỏe / mệt
 *   thỉnh thoảng tự ra chơi (leo thang rồi trượt, cúi ăn, uống nước, đẩy bóng lăn). Chạm đồ chơi: thú của mình chạy ra chơi ngay,
 *   không có thú chơi được thì đồ chơi nảy nhẹ. Mỗi đồ chơi 1 thú (máng ở màn rộng 2 thú).
 * - Chạm / bấm thú hoặc cây: máy tính có chuột hiện khung nổi, điện thoại / máy tính bảng hiện khung trượt từ dưới lên. Thú đang xem thì đứng lại.
 * - Trang trí (25/12/2026): cây xanh, hoa, ao có cá, bướm, chim sẻ, gà con, ốc sên (`zooDecorLayout.js`, hình ở `zooDecor.js`);
 *   không bấm được, không che đồ chơi / ổ trứng, luôn nằm dưới thú; chạy bằng CSS animation, giảm chuyển động thì đứng yên.
 * - Cả cảnh là một lớp xếp chồng riêng (`.zs` isolation trong zoo.css) nên không đè lên menu, thanh trên.
 * - Hiệu năng: chỉ đổi transform (CSS transition), một bộ đếm chung cho cả chuồng; dừng khi tab ẩn hoặc chuồng ra khỏi màn hình;
 *   máy bật "giảm chuyển động" thì thú đứng yên ở vị trí rải đều.
 */
const props = defineProps({
    pets: { type: Array, default: () => [] },
    trees: { type: Array, default: () => [] },
    treeOn: { type: Boolean, default: true },
    treeYear: { type: Number, required: true },
    sharedTree: { type: String, default: null },
});

/* ---------- Kích thước ---------- */
const FENCE_TOP = 20; // hàng rào phía sau (trên cùng chuồng)
const FENCE_FRONT = 24; // hàng rào phía trước (dưới cùng)
const EDGE = 4; // cách cột rào hai bên
const TAG = 20; // cao nhãn tên
const TAG_MAX = 84;
const SCALE = [1, 0.64, 0.82, 1]; // petArt tự thu nhỏ hình theo giai đoạn quanh điểm chân (60, 104) của khung 120

const wide = ref(false); // ≥ 768px: chuồng ngang, thú lớn hơn
const fine = ref(false); // có chuột: khung nổi; không: khung trượt
const reduce = ref(false); // giảm chuyển động
const crowded = computed(() => props.pets.length > 16);

// Cỡ ô (vùng chạm) theo giai đoạn: điện thoại 56 / 72 / 92, máy tính bảng lớn hơn; đông người thì máy tính bảng nhỏ lại một nấc
function boxOf(p) {
    const small = !wide.value || crowded.value;
    if (p.stage === 0) return small ? 60 : 68;
    return (small ? [0, 56, 72, 92] : [0, 64, 84, 108])[p.stage] ?? 72;
}
// Vẽ hình to hơn ô để phần thân (không tính khoảng trống trong khung vẽ) gần bằng ô; chân hình đặt ở đáy ô
function artOf(p, box) {
    const size = p.stage === 0 ? box * 1.68 : (box * 1.4) / SCALE[p.stage];
    return { size: Math.round(size), style: { left: `${(box - size) / 2}px`, top: `${box * 0.96 - (size * 104) / 120}px` } };
}
const TOP = { egg: 0.2, pet: 0.17 }; // đỉnh đầu hình (tỉ lệ ô tính từ trên) để đặt nhãn tên
const tagW = (s) => Math.min(TAG_MAX, 16 + 7 * (s?.length ?? 0)); // bề rộng nhãn ước lượng (chữ 12px đậm)

/* ---------- Cây may mắn ---------- */
// Ô chậu: xếp tối đa 2 hàng (ô hẹp nhất 64px để nhãn tên vẫn đọc được, cây nhỏ lại theo ô);
// nhiều cây hơn thì 2 hàng vuốt ngang trong dải cây (trang không bị tràn ngang)
const TREE_MIN = 64;
const treeScroll = computed(() => props.trees.length > Math.max(1, Math.floor((penW.value - 4) / TREE_MIN)) * 2);
const treeItem = computed(() => {
    const base = wide.value ? 92 : 76;
    const perRow = Math.max(1, Math.ceil(props.trees.length / 2));
    return treeScroll.value ? base - 4 : clamp(Math.floor((penW.value - 4) / perRow), TREE_MIN, base);
});
const treeSize = computed(() => Math.min(wide.value ? 76 : 60, treeItem.value - 8));
// Đỉnh hình cây trong khung vẽ 120 theo giai đoạn (đáy chậu ở 113): hàng chậu chỉ cao bằng cây cao nhất, nhãn đặt sát ngọn từng cây
const TREE_TOP = [56, 58, 38, 14, 2];
const treeTop = (t) => TREE_TOP[t.tree ? t.stage : 0] ?? 2;
const treeMin = computed(() => Math.min(120, ...props.trees.map(treeTop)));
const treeBox = computed(() => Math.round((treeSize.value * (113 - treeMin.value)) / 120) + TAG + 6);
const treeArtStyle = computed(() => ({ bottom: `${Math.round((-7 * treeSize.value) / 120)}px` }));
const treeTagStyle = (t) => ({ top: `${2 + Math.round(((treeTop(t) - treeMin.value) * treeSize.value) / 120)}px` });
const treeLabel = (t) => `${t.tree ? `Cây ${t.tree_name.toLowerCase()}` : 'Chưa chọn cây'} của ${t.name}: ${t.stage_name}, lộc ${t.loc}/${t.goal}`;

/* ---------- Chuồng: vị trí, vai trò ---------- */
const penEl = ref();
const wrapEl = ref();
const penW = ref(0);
const penH = ref(440);
const nest = ref(null);
const animals = ref([]);
const toys = ref([]);
const decor = ref({ pond: null, statics: [], movers: [] });
const els = new Map();
const setEl = (id) => (el) => (el ? els.set(id, el) : els.delete(id));

const roleOf = (p) => (p.mood === 'chet' ? 'ghost' : p.stage === 0 ? 'egg' : p.mood === 'om' || p.mood === 'ngu' ? 'still' : 'walk');
const moves = (a) => a.role === 'walk' || a.role === 'ghost';
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));

function region(a) {
    const W = penW.value;
    const H = penH.value;
    const b = a.box;
    const y0 = FENCE_TOP + TAG + b * 0.85;
    if (a.role === 'ghost') return { x0: EDGE + b / 2, x1: W - EDGE - b / 2, y0, y1: Math.max(y0 + 8, H * 0.42) };
    return { x0: EDGE + b / 2, x1: W - EDGE - b / 2, y0, y1: H - FENCE_FRONT - 2 };
}
function inNest(x, y, b) {
    const n = nest.value;
    return !!n && x + b / 2 > n.x - 6 && x - b / 2 < n.x + n.w + 6 && y + 4 > n.y && y - b < n.y + n.h;
}

/* Đồ chơi: cỡ theo màn hình; slide vẽ trên khung 160 x 136, máng trên khung 100 (dài: 150) x 56 */
const TOY = {
    slide: { label: 'Cầu trượt', say: 'chơi cầu trượt' },
    water: { label: 'Máng nước', say: 'uống nước' },
    food: { label: 'Máng ăn', say: 'ăn' },
    ball: { label: 'Quả bóng', say: 'đá bóng' },
};
const SLIDE = { ladder: [134, 133], top: [114, 50], end: [20, 125] }; // chân thú ở chân thang / trên sàn / cuối máng trượt
const toyOf = (key) => toys.value.find((t) => t.key === key);
const onSlide = (toy, [px, py]) => ({ x: toy.x + (px * toy.w) / 160, y: toy.y + (py * toy.h) / 136 });

/** Đặt đồ chơi vào chuồng rộng W; `big` = ô thú lớn nhất (chừa chỗ cho đầu và nhãn tên khi thú đứng trên cầu trượt, sau máng nước). */
function makeToys(W, big) {
    const s = wide.value ? { slide: 176, trough: 156, troughH: 58, ball: 42 } : { slide: 128, trough: 88, troughH: 49, ball: 34 };
    const headroom = Math.round(big * (1 - TOP.pet)) + TAG + 4; // chân thú phải thấp hơn mức này
    const toy = (key, o) => ({ key, ...TOY[key], slots: Array(o.cap ?? 1).fill(null), dur: 0, rot: 0, bounce: false, ...o });
    const slideH = Math.round((s.slide * 136) / 160);
    const slideY = Math.max(FENCE_TOP + 2, headroom - Math.round((slideH * SLIDE.top[1]) / 136));
    const waterY = Math.max(FENCE_TOP + 6, headroom - Math.round(s.troughH * 0.58));
    const cap = wide.value ? 2 : 1;
    return [
        toy('slide', { x: W - EDGE - s.slide - 2, y: slideY, w: s.slide, h: slideH }),
        toy('water', { x: EDGE + 6, y: waterY, w: s.trough, h: s.troughH, cap }),
        toy('food', { x: W - EDGE - s.trough - 6, y: 0, w: s.trough, h: s.troughH, cap }), // y đặt sau khi biết chiều cao chuồng
        toy('ball', { x: 0, y: 0, w: s.ball, h: s.ball }),
    ];
}
const toyBase = (toy) => (toy.key === 'ball' ? toy.y : toy.y + toy.h); // bóng: (x, y) là điểm chạm đất
/** Đứng ở (x, y) có che đồ chơi không (chỉ xét nơi dừng; đi ngang qua thì được). */
function hitsToy(x, y, b, skip = null) {
    return toys.value.some((t) => {
        if (t.key === skip) return false;
        const left = t.key === 'ball' ? t.x - t.w / 2 : t.x;
        const top = t.key === 'ball' ? t.y - t.h : t.y;
        return x + b * 0.36 > left && x - b * 0.36 < left + t.w && y > top + 6 && y - b * 0.6 < toyBase(t);
    });
}

function layout() {
    const W = penW.value;
    if (!W) return;
    const list = props.pets.map((p, i) => {
        const box = boxOf(p);
        return { id: p.user_id, i, p, role: roleOf(p), box, art: artOf(p, box), x: 0, y: 0, dur: 0, flip: i % 2 === 1, walking: false, hop: false, held: false, lift: false, tagDur: 0, tagEase: 'ease', ease: 'linear', nextAt: 0, arrive: 0, play: null, act: '', z: 0 };
    });
    const eggs = list.filter((a) => a.role === 'egg');
    const ground = list.filter((a) => a.role === 'walk' || a.role === 'still');
    const ghosts = list.filter((a) => a.role === 'ghost');

    // Ổ rơm cho trứng: góc dưới bên trái (chỉ toàn trứng thì ở giữa), nhiều trứng thì ổ rộng ra
    let n = null;
    if (eggs.length) {
        const eb = eggs[0].box;
        const cellW = Math.max(eb + 8, TAG_MAX);
        const cellH = eb + TAG + 6;
        const maxCols = Math.max(1, Math.floor((W - 2 * EDGE - 16) / cellW));
        const half = Math.max(1, Math.ceil(maxCols / 2));
        const cols = ground.length && eggs.length <= half * 2 ? Math.min(eggs.length, half) : Math.min(eggs.length, maxCols);
        const rows = Math.ceil(eggs.length / cols);
        n = { cols, rows, cellW, cellH, w: cols * cellW + 16, h: rows * cellH + 10 };
    }

    // Chiều cao chuồng: điện thoại cao 440 cho tới 8 con, đông hơn thì cao thêm; máy tính bảng / máy tính ngang 16:9 (420–600).
    // Cao thêm khi diện tích cỏ không đủ cho mỗi con một khoảng thoáng
    const count = list.length;
    const big = ground.length ? Math.max(...ground.map((a) => a.box)) : 0;
    const gear = count ? makeToys(W, big || boxOf({ stage: 1 })) : [];
    const [slide, , food, ball] = gear;
    const area = ground.reduce((s, a) => s + (a.box + 14) ** 2 * 1.15, 0) + (n ? n.w * n.h : 0) + gear.reduce((s, t) => s + (t.w + 10) * (t.h + 14), 0);
    const need = Math.round(FENCE_TOP + TAG + big * 0.85 + FENCE_FRONT + area / Math.max(1, W - 2 * EDGE));
    let H = wide.value ? clamp(Math.max(Math.round((W * 9) / 16), need), 420, 600) : Math.max(440 + Math.max(0, count - 8) * 28, need);
    if (!count) H = wide.value ? 260 : 220;
    // Máng ăn nằm góc dưới phải; ổ trứng rộng tới đó thì máng ăn nằm ngay trên ổ
    const foodUp = !!n && (ground.length ? EDGE + 6 : (W - n.w) / 2) + n.w + 10 > food.x;
    if (n) {
        const top = slide.y + slide.h + (foodUp ? food.h + 20 : 0);
        H = Math.max(H, FENCE_TOP + FENCE_FRONT + n.h + (ground.length ? 200 : 40), top + (ground.length ? big : 0) + n.h + FENCE_FRONT + 12);
    }
    penH.value = H;
    if (n) {
        n.x = ground.length ? EDGE + 6 : (W - n.w) / 2;
        n.y = H - FENCE_FRONT - n.h - 2;
    }
    nest.value = n;
    if (gear.length) {
        food.y = (foodUp ? n.y - 8 : H - FENCE_FRONT - 4) - food.h;
        ball.x = W * (n && ground.length ? 0.62 : 0.42);
        ball.y = H - FENCE_FRONT - (wide.value ? 46 : 22);
        if (inNest(ball.x, ball.y, ball.w) || ball.x + ball.w > food.x) ball.x = n ? (n.x + n.w + food.x) / 2 : ball.x;
        if (inNest(ball.x, ball.y, ball.w) || (n && ball.x + ball.w / 2 + 4 > food.x)) Object.assign(ball, { x: W * 0.4, y: n.y - 10 });
    }
    toys.value = gear;
    decor.value = placeDecor({ W, H, wide: wide.value, toys: gear, nest: n, top: FENCE_TOP, bottom: FENCE_FRONT, edge: EDGE });

    eggs.forEach((a, i) => {
        const c = i % n.cols;
        const r = Math.floor(i / n.cols);
        a.x = n.x + 8 + c * n.cellW + n.cellW / 2;
        a.y = n.y + 6 + (r + 1) * n.cellH - 4;
    });

    // Thú trên cỏ: rải đều theo lưới (hàng lẻ lệch nửa ô), bỏ các ô trùng ổ trứng
    if (ground.length) {
        const big = Math.max(...ground.map((a) => a.box));
        const r = region({ role: 'walk', box: big });
        const aw = Math.max(1, r.x1 - r.x0);
        const ah = Math.max(1, r.y1 - r.y0);
        let cols = Math.max(1, Math.round(Math.sqrt((ground.length * aw) / ah)));
        let cells = [];
        for (let t = 0; t < 10 && cells.length < ground.length; t++) {
            const rows = Math.max(1, Math.ceil(ground.length / cols)) + (t >> 1);
            cells = [];
            for (let ri = 0; ri < rows; ri++) {
                for (let ci = 0; ci < cols; ci++) {
                    const shift = rows > 1 && ri % 2 ? 0.25 : -0.25;
                    const x = r.x0 + (aw * (ci + 0.5 + (cols > 1 ? shift : 0))) / cols;
                    const y = r.y0 + (ah * (ri + 0.5)) / rows;
                    if (!inNest(x, y, big) && !hitsToy(clamp(x, r.x0, r.x1), y, big)) cells.push({ x: clamp(x, r.x0, r.x1), y });
                }
            }
            if (cells.length < ground.length) cols++;
        }
        ground.forEach((a, i) => {
            const c = cells[i] ?? { x: r.x0 + Math.random() * aw, y: r.y0 + Math.random() * ah };
            a.x = c.x;
            a.y = clamp(c.y + a.box * 0.15, r.y0, r.y1);
        });
    }
    ghosts.forEach((a, i) => {
        const r = region(a);
        a.x = r.x0 + ((r.x1 - r.x0) * (i + 0.5)) / ghosts.length;
        a.y = r.y0 + (r.y1 - r.y0) * (i % 2 ? 0.75 : 0.25);
    });

    animals.value = list;
    lifts();
    start();
}

// Nhãn tên so le: hai nhãn chồng nhau thì nhãn của con đứng sau (y nhỏ hơn) nâng lên một bậc
const tagTop = (a) => a.y - a.box * (1 - (a.role === 'egg' ? TOP.egg : TOP.pet)) - TAG - 2;
// Nhãn đi cùng thú bằng transition riêng: đổi so le giữa chừng thì chỉ chạy nốt thời gian còn lại để nhãn không tụt lại sau thú
function lifts(t = performance.now()) {
    const list = animals.value;
    for (const a of list) {
        const lift = list.some(
            (b) =>
                b !== a &&
                Math.abs(b.x - a.x) < (tagW(a.p.short) + tagW(b.p.short)) / 2 + 2 &&
                Math.abs(tagTop(b) - tagTop(a)) < TAG + 2 &&
                (b.y > a.y || (b.y === a.y && b.i < a.i)),
        );
        if (lift === a.lift) continue;
        a.lift = lift;
        if (a.dur && t < a.arrive) {
            a.tagDur = (a.arrive - t) / 1000;
            a.tagEase = a.ease;
        } else {
            a.tagDur = 0.3;
            a.tagEase = 'ease';
        }
    }
}

/* ---------- Đi lại: một bộ đếm chung ---------- */
let timer = null;
const visible = ref(true); // tab đang hiện
const inView = ref(true); // chuồng đang trong màn hình
const paused = computed(() => !visible.value || !inView.value);

const speedOf = (a) => (a.role === 'ghost' ? 12 : 30 + a.box * 0.15) * (a.p.mood === 'met' ? 0.5 : 1); // px mỗi giây
/** Cho thú đi tới (x, y): `dur` giây, hoặc tính theo `speed`. */
function go(a, x, y, t, { speed = speedOf(a), min = 0.3, max = 12, dur = null, ease = 'linear', walking = true } = {}) {
    const dx = x - a.x;
    if (Math.abs(dx) > 4) a.flip = dx < 0;
    a.dur = dur ?? clamp(Math.hypot(dx, y - a.y) / speed, min, max);
    a.ease = ease;
    a.tagDur = a.dur;
    a.tagEase = ease;
    a.x = x;
    a.y = y;
    a.walking = walking;
    a.arrive = t + a.dur * 1000;
}
function move(a, t) {
    const r = region(a);
    const maxR = Math.max(90, penW.value * 0.45);
    let best = null;
    let bestScore = -Infinity;
    const ok = [];
    for (let k = 0; k < 14; k++) {
        const ang = Math.random() * Math.PI * 2;
        const d = 30 + Math.random() * (maxR - 30);
        const x = clamp(a.x + Math.cos(ang) * d, r.x0, r.x1);
        const y = clamp(a.y + Math.sin(ang) * d * 0.6, r.y0, r.y1);
        if (Math.abs(x - a.x) + Math.abs(y - a.y) < 20) continue;
        if (a.role !== 'ghost' && (inNest(x, y, a.box) || hitsToy(x, y, a.box))) continue;
        let score = Infinity;
        for (const b of animals.value) {
            if (b !== a) score = Math.min(score, Math.hypot(b.x - x, (b.y - y) * 1.3) - ((a.box + b.box) / 2) * 0.95);
        }
        if (score >= 0) ok.push({ x, y }); // đủ xa các con khác (tính theo đích đang đi tới của chúng)
        if (score > bestScore) {
            bestScore = score;
            best = { x, y };
        }
    }
    if (ok.length) best = ok[Math.floor(Math.random() * ok.length)];
    else if (bestScore < -a.box * 0.2) best = null; // chật quá: đứng yên chờ lượt sau
    if (!best) {
        a.nextAt = t + 1500 + Math.random() * 1500;
        return;
    }
    a.z = 0;
    go(a, best.x, best.y, t, { min: 0.8, walking: a.role === 'walk' });
    a.nextAt = a.arrive + 2000 + Math.random() * 3000; // tới nơi nghỉ 2–5 giây rồi đi tiếp
}

/* ---------- Chơi đồ chơi ----------
   a.play = { key, slot, step, until, left }: tới `until` thì sang bước kế. Chỗ chơi giữ ở toy.slots để không quá số thú. */
const PLAY_CHANCE = 0.28;
const free = (toy) => toy.slots.indexOf(null);
/** Chỗ thú đứng khi bắt đầu chơi. Bóng: đứng phía đối diện hướng lăn, kèm nơi bóng sẽ lăn tới. */
function spot(a, toy, slot) {
    const r = region(a);
    if (toy.key === 'slide') {
        const p = onSlide(toy, SLIDE.ladder);
        return { x: clamp(p.x, r.x0, r.x1), y: p.y };
    }
    if (toy.key !== 'ball') {
        const off = toy.slots.length > 1 ? [-0.25, 0.25][slot] : 0;
        return { x: clamp(toy.x + toy.w * (0.5 + off), r.x0, r.x1), y: toy.y + toy.h * 0.58 };
    }
    const gap = a.box * 0.36 + toy.w / 2;
    const W = penW.value;
    const half = toy.w / 2 + EDGE + 2;
    let best = null;
    for (let k = 0; k < 24; k++) {
        const dir = k % 2 ? 1 : -1;
        const x = toy.x - dir * gap;
        const to = { x: toy.x + dir * (70 + Math.random() * W * 0.35), y: clamp(toy.y + (Math.random() - 0.5) * 90, r.y0, r.y1) };
        if (to.x < half || to.x > W - half) continue;
        if (k < 12 && (x < r.x0 || x > r.x1)) continue; // bóng sát rào: hết cách thì đứng ngay sau bóng mà đẩy ra
        if (inNest(to.x, to.y, toy.w) || hitsToy(to.x, to.y, toy.w, 'ball')) continue;
        best = { x: clamp(x, r.x0, r.x1), y: clamp(toy.y - 2, r.y0, r.y1), to };
        break;
    }
    return best;
}
function startPlay(a, toy, t, { fast = false, left = 0 } = {}) {
    const slot = free(toy);
    if (slot < 0) return false;
    const at = spot(a, toy, slot);
    if (!at) return false;
    toy.slots[slot] = a.id;
    a.act = fast ? 'run' : '';
    a.z = 0;
    go(a, at.x, at.y, t, { speed: speedOf(a) * (fast ? 3.4 : 1.2), max: fast ? 2.5 : 12 }); // được gọi thì tới nơi trong 2,5 giây
    a.play = { key: toy.key, slot, step: 'go', until: a.arrive, to: at.to, left, fast };
    return true;
}
/** Thôi chơi, trả chỗ. Giữ lớp vẽ (a.z) tới lần đi kế tiếp để thú đang trên cầu trượt không chui ra sau. */
function stopPlay(a) {
    const toy = a.play && toyOf(a.play.key);
    if (toy) toy.slots = toy.slots.map((id) => (id === a.id ? null : id));
    a.play = null;
    a.act = '';
}
function leave(a, t) {
    stopPlay(a);
    move(a, t);
}
function rollBall(toy, to) {
    const d = to.x - toy.x;
    toy.dur = clamp(Math.abs(d) / 110, 0.7, 1.8);
    toy.rot += (d / (Math.PI * toy.w)) * 360;
    toy.x = to.x;
    toy.y = to.y;
}
function step(a, t) {
    const pl = a.play;
    const toy = toyOf(pl.key);
    const wait = (name, ms) => {
        pl.step = name;
        pl.until = t + ms;
    };
    if (!toy) return stopPlay(a);
    if (toy.key === 'slide') {
        const z = Math.round(toyBase(toy)) + 2;
        if (pl.step === 'go') {
            const p = onSlide(toy, SLIDE.top);
            a.z = z;
            a.act = '';
            go(a, p.x, p.y, t, { dur: a.p.mood === 'met' ? 2 : 1.3 });
            a.flip = true;
            wait('climb', a.dur * 1000);
        } else if (pl.step === 'climb') wait('top', 450);
        else if (pl.step === 'top') {
            const p = onSlide(toy, SLIDE.end);
            a.act = 'slide';
            go(a, p.x, p.y, t, { dur: 0.85, ease: 'cubic-bezier(0.5, 0.05, 0.75, 0.75)', walking: false });
            wait('slide', a.dur * 1000);
        } else if (pl.step === 'slide') {
            a.act = '';
            hop(a);
            wait('end', 900);
        } else {
            const again = Math.random() < 0.35;
            stopPlay(a);
            if (!(again && startPlay(a, toy, t))) move(a, t);
        }
    } else if (toy.key === 'ball') {
        if (pl.step === 'go') {
            a.act = 'push';
            a.flip = pl.to.x < toy.x;
            rollBall(toy, pl.to);
            wait('push', 500);
        } else if (pl.step === 'push') {
            a.act = '';
            hop(a);
            wait('end', 900);
        } else {
            const { left, fast } = pl;
            stopPlay(a);
            if (!(left > 0 && startPlay(a, toy, t, { left: left - 1, fast }))) move(a, t);
        }
    } else if (pl.step === 'go') {
        a.act = toy.key === 'food' ? 'eat' : 'drink';
        wait('use', 3500 + Math.random() * 2500);
    } else leave(a, t);
}
/** Đang có thú ăn / uống ở máng này (để vẽ vụn thức ăn, gợn nước). */
const inUse = (toy) => animals.value.some((a) => a.play?.key === toy.key && a.play.step === 'use');

/* Chạm đồ chơi: gọi thú của mình ra chơi ngay */
const say = ref('');
const sayTop = ref(0); // lời nhắn hiện sát đồ chơi vừa chạm (chuồng trên điện thoại có thể cao hơn màn hình)
let sayTimer = null;
function tell(text, toy) {
    say.value = text;
    sayTop.value = toy.key === 'slide' || toy.key === 'water' ? toyBase(toy) + 10 : toyBase(toy) - toy.h - 46;
    clearTimeout(sayTimer);
    sayTimer = setTimeout(() => (say.value = ''), 2600);
}
const WHY = { chet: 'đã chết', om: 'đang ốm', ngu: 'đang ngủ' };
function playToy(key) {
    const toy = toyOf(key);
    if (!toy) return;
    close();
    toy.bounce = false;
    requestAnimationFrame(() => {
        toy.bounce = true;
        setTimeout(() => (toy.bounce = false), 550);
    });
    const me = animals.value.find((a) => a.p.me);
    if (!me) return tell(`${toy.label} của cả vườn thú.`, toy);
    if (me.role !== 'walk') return tell(`${me.p.pet_name} của bạn ${me.p.stage === 0 ? 'còn trong trứng' : WHY[me.p.mood]}, chưa ra chơi được.`, toy);
    if (me.play?.key === key && (me.play.step !== 'go' || me.play.fast)) return; // đang chơi rồi; đang thong thả đi tới thì cho chạy
    const t = performance.now();
    stopPlay(me);
    // Đồ chơi đang đủ thú: con tới trước nhường chỗ
    if (free(toy) < 0) {
        const other = animals.value.find((a) => a.id === toy.slots[0]);
        toy.slots = toy.slots.map((id, i) => (i ? id : null));
        if (other) {
            syncPos(other);
            leave(other, t);
        }
    }
    syncPos(me);
    me.hop = false;
    if (reduce.value) {
        // Giảm chuyển động: đặt thú cạnh đồ chơi, không chạy
        const at = key === 'slide' ? onSlide(toy, SLIDE.end) : spot(me, toy, 0);
        if (at) Object.assign(me, { x: at.x, y: at.y, z: key === 'slide' ? Math.round(toyBase(toy)) + 2 : 0 });
        lifts(t);
    } else {
        startPlay(me, toy, t, { fast: true, left: key === 'ball' ? 2 : 0 });
        lifts(t);
        start();
    }
    tell(`${me.p.pet_name} của bạn ra ${toy.say}.`, toy);
}
function hop(a) {
    a.hop = false;
    requestAnimationFrame(() => {
        a.hop = true;
        setTimeout(() => (a.hop = false), 750);
    });
}
function tick() {
    const t = performance.now();
    let moved = false;
    for (const a of animals.value) {
        // Tới nơi: bỏ transition (đổi nhãn so le sau đó chỉ trượt nhanh), thú khỏe thỉnh thoảng nhảy
        if (a.dur && t >= a.arrive) {
            const walked = a.walking;
            a.dur = 0;
            a.tagDur = 0.3;
            a.tagEase = 'ease';
            a.walking = false;
            if (walked && !a.play && a.p.mood === 'khoe' && Math.random() < 0.3) hop(a);
        }
        if (a.play) {
            if (!a.held && t >= a.play.until) {
                step(a, t);
                moved = true;
            }
        } else if (moves(a) && !a.held && t >= a.nextAt) {
            const open = a.role === 'walk' && Math.random() < PLAY_CHANCE ? toys.value.filter((x) => free(x) >= 0) : [];
            const toy = open[Math.floor(Math.random() * open.length)];
            if (!(toy && startPlay(a, toy, t, { left: toy.key === 'ball' && Math.random() < 0.5 ? 1 : 0 }))) move(a, t);
            moved = true;
        }
    }
    if (moved) lifts(t);
}
function start() {
    const run = !reduce.value && !paused.value && animals.value.some(moves);
    if (run && !timer) {
        const t = performance.now();
        for (const a of animals.value) if (a.nextAt < t) a.nextAt = t + 400 + Math.random() * 2600; // không đi cùng lúc
        timer = setInterval(tick, 250);
    } else if (!run && timer) {
        clearInterval(timer);
        timer = null;
    }
}

/* ---------- Xem chi tiết ---------- */
const sel = ref(null); // { kind, item, id }
const pos = ref({});
const panelEl = ref();
let lastEl = null;

/** Lấy vị trí đang hiện trên màn hình (giữa đường đi) làm vị trí của thú. */
function syncPos(a) {
    const el = els.get(a.id);
    if (!el || !moves(a) || reduce.value) return;
    const m = new DOMMatrixReadOnly(getComputedStyle(el).transform);
    a.x = m.m41 + a.box / 2;
    a.y = m.m42 + a.box;
}
function freeze(a) {
    syncPos(a);
    stopPlay(a);
    a.dur = 0;
    a.tagDur = 0;
    a.walking = false;
    a.held = true;
}
function release() {
    const t = performance.now();
    for (const a of animals.value) {
        if (a.held) {
            a.held = false;
            a.nextAt = t + 1500;
        }
    }
}
function place(el) {
    const wrap = wrapEl.value;
    if (!wrap || !el) return;
    const wr = wrap.getBoundingClientRect();
    const r = el.getBoundingClientRect();
    const tag = el.querySelector?.('.zs-tag') ?? document.querySelector(`[data-tag="${el.dataset.id}"]`);
    const top = Math.min(r.top, tag?.getBoundingClientRect().top ?? r.top) - wr.top;
    const w = Math.min(320, wr.width - 16);
    const left = clamp(r.left + r.width / 2 - wr.left - w / 2, 8, wr.width - w - 8);
    pos.value = top > wr.height / 2 ? { left: `${left}px`, bottom: `${wr.height - top + 6}px`, width: `${w}px` } : { left: `${left}px`, top: `${r.bottom - wr.top + 6}px`, width: `${w}px` };
}
function pick(kind, item, ev) {
    const id = `${kind}-${item.user_id}`;
    if (sel.value?.id === id) return close(true);
    release();
    lastEl = ev.currentTarget;
    if (kind === 'pet') {
        const a = animals.value.find((x) => x.id === item.user_id);
        if (a) {
            freeze(a);
            if (a.role !== 'ghost' && a.p.mood !== 'om' && !reduce.value) hop(a); // chào
        }
    }
    sel.value = { kind, item, id };
    if (fine.value) {
        nextTick(() => {
            place(lastEl);
            if (ev.detail === 0) panelEl.value?.focus(); // mở bằng bàn phím: đưa con trỏ vào khung
        });
    }
}
function close(returnFocus = false) {
    sel.value = null;
    release();
    if (returnFocus) lastEl?.focus();
}
function onDocDown(e) {
    if (!sel.value || !fine.value || panelEl.value?.contains(e.target) || e.target.closest?.('.zs-pet, .zs-tree, .zs-toy')) return;
    close();
}
function onKey(e) {
    if (e.key === 'Escape' && sel.value) close(true);
}

/* ---------- Theo dõi màn hình ---------- */
let ro = null;
let io = null;
const mqs = [];
function watchMq(query, target, after) {
    const mq = window.matchMedia(query);
    target.value = mq.matches;
    const fn = () => {
        target.value = mq.matches;
        after?.();
    };
    mq.addEventListener('change', fn);
    mqs.push([mq, fn]);
}
const onVis = () => {
    visible.value = !document.hidden;
};
onMounted(() => {
    watchMq('(min-width: 768px)', wide, layout);
    watchMq('(hover: hover) and (pointer: fine)', fine, () => close());
    watchMq('(prefers-reduced-motion: reduce)', reduce, layout);
    visible.value = !document.hidden;
    document.addEventListener('visibilitychange', onVis);
    document.addEventListener('pointerdown', onDocDown);
    document.addEventListener('keydown', onKey);
    ro = new ResizeObserver(() => {
        const w = penEl.value?.clientWidth ?? 0;
        if (Math.abs(w - penW.value) > 2) {
            penW.value = w;
            close();
            layout();
        }
    });
    ro.observe(penEl.value);
    io = new IntersectionObserver(([e]) => (inView.value = e.isIntersecting));
    io.observe(penEl.value);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    clearTimeout(sayTimer);
    timer = null;
    ro?.disconnect();
    io?.disconnect();
    for (const [mq, fn] of mqs) mq.removeEventListener('change', fn);
    document.removeEventListener('visibilitychange', onVis);
    document.removeEventListener('pointerdown', onDocDown);
    document.removeEventListener('keydown', onKey);
});
watch(paused, start);
watch(() => props.pets, layout);

/* ---------- Hiển thị ---------- */
const animalStyle = (a) => ({
    width: `${a.box}px`,
    height: `${a.box}px`,
    transform: `translate3d(${a.x - a.box / 2}px, ${a.y - a.box}px, 0)`,
    transition: a.dur ? `transform ${a.dur}s ${a.ease}` : 'none',
    zIndex: a.role === 'ghost' ? 900 + Math.round(a.y) : a.z || Math.round(a.y),
});
// Bóng: nút tối thiểu 44px, điểm chạm đất ở giữa đáy nút; đồ chơi khác nằm yên
const BALL_HIT = 44;
const toyStyle = (t) => {
    const ball = t.key === 'ball';
    const w = ball ? Math.max(BALL_HIT, t.w) : t.w;
    const h = ball ? w : t.h;
    return {
        width: `${w}px`,
        height: `${h}px`,
        transform: ball ? `translate3d(${t.x - w / 2}px, ${t.y - h}px, 0)` : `translate3d(${t.x}px, ${t.y}px, 0)`,
        transition: t.dur && !reduce.value ? `transform ${t.dur}s cubic-bezier(0.2, 0.7, 0.4, 1)` : 'none',
        zIndex: Math.round(toyBase(t)),
    };
};
const ballStyle = (t) => ({ width: `${t.w}px`, height: `${t.w}px`, marginLeft: `${-t.w / 2}px` });
const spinStyle = (t) => ({ transform: `rotate(${t.rot}deg)`, transition: t.dur && !reduce.value ? `transform ${t.dur}s cubic-bezier(0.2, 0.7, 0.4, 1)` : 'none' });
// Nhãn không ra ngoài chuồng khi thú đứng sát rào hai bên
const tagX = (a) => clamp(a.x, tagW(a.p.short) / 2 + 2, penW.value - tagW(a.p.short) / 2 - 2);
const tagStyle = (a) => ({
    transform: `translate3d(${tagX(a)}px, ${tagTop(a) - (a.lift ? TAG + 2 : 0)}px, 0) translateX(-50%)`,
    transition: a.tagDur ? `transform ${a.tagDur}s ${a.tagEase}` : 'none',
});
const petLabel = (p) => `${p.pet_name} của ${p.name}: ${p.stage_name}, ${p.mood_name}${p.frame ? `, khung ${p.frame.name}` : ''}`;
const delay = (i) => `${-((i * 0.37) % 3).toFixed(2)}s`;
const TUFTS = [
    [8, 30],
    [26, 62],
    [47, 38],
    [71, 74],
    [88, 44],
    [60, 90],
    [16, 82],
    [36, 18],
    [82, 20],
];
const FLOWERS = [
    [20, 44, '#f6a3be'],
    [66, 30, '#f8d36a'],
    [90, 66, '#f6a3be'],
    [40, 80, '#ffffff'],
];
const sheetOpen = computed({
    get: () => !!sel.value && !fine.value,
    set: (v) => !v && close(),
});
</script>

<template>
    <div ref="wrapEl" class="zs" :class="{ 'is-paused': paused, 'is-wide': wide, 'is-still': reduce }">
        <!-- Dải cây may mắn phía sau hàng rào -->
        <div v-if="treeOn" class="zs-back">
            <p v-if="trees.length" class="zs-back-title">
                <i class="pi pi-sun" aria-hidden="true" /> Cây may mắn {{ treeYear }} · {{ sharedTree ? `cả tiệm trồng ${sharedTree.toLowerCase()}` : 'mỗi người một cây' }}
                <small v-if="treeScroll">· vuốt ngang xem thêm</small>
            </p>
            <ul v-if="trees.length" class="zs-trees" :class="{ 'is-scroll': treeScroll }" aria-label="Cây may mắn của mọi người">
                <li v-for="(t, i) in trees" :key="t.user_id">
                    <button
                        type="button"
                        class="zs-tree"
                        :class="{ 'is-sel': sel?.id === `tree-${t.user_id}` }"
                        :style="{ width: `${treeItem}px`, height: `${treeBox}px` }"
                        :aria-label="treeLabel(t)"
                        aria-haspopup="dialog"
                        @click="pick('tree', t, $event)"
                    >
                        <span class="zs-tag" :class="{ 'is-me': t.me }" :style="treeTagStyle(t)">{{ t.short }}</span>
                        <TreeArt :tree="t.tree || 'dao'" :stage="t.tree ? t.stage : 0" :size="treeSize" :style="treeArtStyle" :delay="delay(i)" :still="reduce" decorative />
                        <span v-if="!t.tree" class="zs-tree-q" aria-hidden="true">?</span>
                    </button>
                </li>
            </ul>
            <p v-else class="zs-sign"><span>Cây may mắn bắt đầu 1/1/{{ treeYear }}</span></p>
        </div>

        <div ref="penEl" class="zs-pen" :style="{ height: `${penH}px` }" role="group" :aria-label="`Chuồng thú: ${pets.length} thú. Chạm vào thú để xem chi tiết, chạm vào đồ chơi để gọi thú của bạn ra chơi.`">
            <svg class="zs-ground" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 62C18 54 30 70 48 66S78 48 100 54L100 66C80 60 66 78 48 80S16 66 0 76Z" fill="#e6cfa0" />
                <path d="M0 64C18 57 30 72 48 68S78 51 100 56" fill="none" stroke="#d7bb85" stroke-width="0.5" vector-effect="non-scaling-stroke" />
            </svg>
            <span v-for="(t, i) in TUFTS" :key="`t${i}`" class="zs-tuft" :style="{ left: `${t[0]}%`, top: `${t[1]}%` }" aria-hidden="true" />
            <span v-for="(f, i) in FLOWERS" :key="`f${i}`" class="zs-flower" :style="{ left: `${f[0]}%`, top: `${f[1]}%`, '--c': f[2] }" aria-hidden="true" />
            <svg class="zs-fence is-back" width="100%" :height="FENCE_TOP" aria-hidden="true">
                <defs>
                    <pattern id="zs-picket" width="14" height="24" patternUnits="userSpaceOnUse">
                        <path d="M2.5 24V6.5L7 2l4.5 4.5V24Z" fill="#dcaa72" stroke="#a8713f" stroke-width="1" />
                    </pattern>
                </defs>
                <rect y="7" width="100%" height="3" fill="#b9824c" />
                <rect y="14" width="100%" height="3" fill="#b9824c" />
                <rect width="100%" height="100%" fill="url(#zs-picket)" />
            </svg>
            <div v-if="nest" class="zs-nest" :style="{ left: `${nest.x}px`, top: `${nest.y}px`, width: `${nest.w}px`, height: `${nest.h}px` }" aria-hidden="true" />

            <!-- Trang trí: cây, hoa, ao có cá, thú nhỏ (không bấm được; lớp vẽ theo chân hình như thú) -->
            <div v-if="decor.pond" class="zd-pond" :style="decor.pond.style" aria-hidden="true">
                <ZooDecor kind="ao" :size="decor.pond.s" />
                <span v-for="(f, i) in decor.pond.fish" :key="`ca${i}`" class="zd-fish" :style="f.style"><ZooDecor kind="ca" :tint="f.tint" :size="f.s" /></span>
            </div>
            <span v-for="(d, i) in decor.statics" :key="`d${i}`" class="zd-item" :style="d.style" aria-hidden="true"><ZooDecor :kind="d.kind" :tint="d.tint" :size="d.s" /></span>
            <span v-for="(m, i) in decor.movers" :key="`m${i}`" class="zd-move" :class="`is-${m.kind}`" :style="m.style" aria-hidden="true">
                <span class="zd-in" :style="m.inner"><ZooDecor :kind="m.kind" :tint="m.tint" :size="m.s" /></span>
            </span>

            <!-- Đồ chơi: chạm để gọi thú của mình ra chơi -->
            <button
                v-for="t in toys"
                :key="t.key"
                type="button"
                class="zs-toy"
                :class="`is-${t.key}`"
                :style="toyStyle(t)"
                :aria-label="`${t.label}: gọi thú của bạn ra chơi`"
                :title="t.label"
                @click="playToy(t.key)"
            >
                <span class="zs-toy-in" :class="{ 'is-bounce': t.bounce }">
                    <span v-if="t.key === 'ball'" class="zs-ball" :style="ballStyle(t)">
                        <span :style="spinStyle(t)"><ZooToy kind="ball" /></span>
                    </span>
                    <ZooToy v-else :kind="t.key" :long="t.slots.length > 1" :active="!reduce && inUse(t)" />
                </span>
            </button>

            <button
                v-for="a in animals"
                :key="a.id"
                :ref="setEl(a.id)"
                type="button"
                class="zs-pet"
                :class="[`is-${a.role}`, { 'is-me': a.p.me, 'is-sel': sel?.id === `pet-${a.id}` }]"
                :style="animalStyle(a)"
                :aria-label="petLabel(a.p)"
                aria-haspopup="dialog"
                :data-id="a.id"
                @click="pick('pet', a.p, $event)"
            >
                <span class="zs-face" :class="{ 'is-flip': a.flip }">
                    <span class="zs-bob" :class="[a.act && `is-${a.act}`, { 'is-walk': a.walking && a.act !== 'run' }]">
                        <PetArt
                            :species="a.p.species"
                            :stage="a.p.stage"
                            :mood="a.p.mood"
                            :size="a.art.size"
                            :style="a.art.style"
                            :jump="a.hop"
                            :still="reduce"
                            :delay="delay(a.i)"
                            decorative
                        />
                    </span>
                </span>
                <span v-if="a.p.mood === 'ngu'" class="zs-zzz" aria-hidden="true">z<b>z</b><i>Z</i></span>
            </button>

            <!-- Nhãn tên: lớp riêng trên cùng (không bị thú phía trước che, không lật theo hướng đi) -->
            <span
                v-for="a in animals"
                :key="`n${a.id}`"
                class="zs-tag zs-tag-float"
                :class="[{ 'is-me': a.p.me, 'is-ghost': a.role === 'ghost' }, a.p.frame ? `has-frame-line is-frame-${a.p.frame.key}` : null]"
                :style="tagStyle(a)"
                :data-tag="a.id"
                aria-hidden="true"
                >{{ a.p.short }}</span
            >

            <svg class="zs-fence is-front" width="100%" :height="FENCE_FRONT" aria-hidden="true">
                <rect y="9" width="100%" height="3" fill="#b9824c" />
                <rect y="17" width="100%" height="3" fill="#b9824c" />
                <rect width="100%" height="100%" fill="url(#zs-picket)" />
            </svg>
            <p class="zs-say" :style="{ top: `${sayTop}px` }" role="status">{{ say }}</p>
            <p v-if="!pets.length" class="zs-empty">Chưa có ai nuôi thú tháng này.</p>
        </div>

        <!-- Máy tính: khung nổi cạnh thú / cây -->
        <div v-if="fine && sel" ref="panelEl" class="zs-panel" :style="pos" role="dialog" :aria-label="sel.item.name" tabindex="-1">
            <Button class="zs-close" icon="pi pi-times" text rounded size="small" aria-label="Đóng" @click="close(true)" />
            <ZooInfo :kind="sel.kind" :item="sel.item" />
        </div>
    </div>

    <!-- Điện thoại, máy tính bảng: khung trượt từ dưới lên -->
    <Drawer v-model:visible="sheetOpen" position="bottom" class="cc-cal-sheet zs-sheet" :header="sel?.item.name ?? ''" :style="{ height: 'auto', maxHeight: '85vh' }">
        <ZooInfo v-if="sel" :kind="sel.kind" :item="sel.item" :showName="false" />
    </Drawer>
</template>
