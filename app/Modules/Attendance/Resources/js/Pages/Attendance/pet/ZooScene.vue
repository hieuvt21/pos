<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import PetArt from './PetArt.vue';
import TreeArt from './TreeArt.vue';
import ZooInfo from './ZooInfo.vue';
import './zoo.css';

/**
 * Cảnh Vườn thú (17/12/2026, đợt 13): một chuồng chung (tháng này mọi người nuôi cùng một linh vật), hàng rào gỗ, nền cỏ, lối đi đất.
 * - Dải trên cùng (sau hàng rào): chậu cây may mắn của mọi người, nhãn tên ngắn trên mỗi chậu. Trước năm có cây: biển gỗ.
 * - Trứng nằm trong ổ rơm ở góc chuồng (thỉnh thoảng lắc). Thú khỏe / mệt đi lại (mệt đi chậm bằng nửa), ốm ngồi run, ngủ (ngày tiệm nghỉ)
 *   nằm yên có "Zzz", chết thì hồn bay chậm ở phần trên chuồng. Nhãn tên ngắn trên đầu (không lật theo hướng đi), thú của mình nhãn xanh,
 *   viền nhãn theo màu khung. Hai nhãn gần nhau thì nhãn con phía sau nâng lên (so le).
 * - Chạm / bấm thú hoặc cây: máy tính có chuột hiện khung nổi, điện thoại / máy tính bảng hiện khung trượt từ dưới lên. Thú đang xem thì đứng lại.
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

function layout() {
    const W = penW.value;
    if (!W) return;
    const list = props.pets.map((p, i) => {
        const box = boxOf(p);
        return { id: p.user_id, i, p, role: roleOf(p), box, art: artOf(p, box), x: 0, y: 0, dur: 0, flip: i % 2 === 1, walking: false, hop: false, held: false, lift: false, tagDur: 0, tagEase: 'ease', nextAt: 0, arrive: 0 };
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
    const area = ground.reduce((s, a) => s + (a.box + 14) ** 2 * 1.15, 0) + (n ? n.w * n.h : 0);
    const need = Math.round(FENCE_TOP + TAG + big * 0.85 + FENCE_FRONT + area / Math.max(1, W - 2 * EDGE));
    let H = wide.value ? clamp(Math.max(Math.round((W * 9) / 16), need), 420, 600) : Math.max(440 + Math.max(0, count - 8) * 28, need);
    if (!count) H = wide.value ? 260 : 220;
    if (n) H = Math.max(H, FENCE_TOP + FENCE_FRONT + n.h + (ground.length ? 200 : 40));
    penH.value = H;
    if (n) {
        n.x = ground.length ? EDGE + 6 : (W - n.w) / 2;
        n.y = H - FENCE_FRONT - n.h - 2;
    }
    nest.value = n;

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
                    if (!inNest(x, y, big)) cells.push({ x: clamp(x, r.x0, r.x1), y });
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
            a.tagEase = 'linear';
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
        if (a.role !== 'ghost' && inNest(x, y, a.box)) continue;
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
    const dx = best.x - a.x;
    if (Math.abs(dx) > 4) a.flip = dx < 0;
    const speed = (a.role === 'ghost' ? 12 : 30 + a.box * 0.15) * (a.p.mood === 'met' ? 0.5 : 1); // px mỗi giây
    const dur = clamp(Math.hypot(dx, best.y - a.y) / speed, 0.8, 12);
    a.dur = dur;
    a.tagDur = dur;
    a.tagEase = 'linear';
    a.x = best.x;
    a.y = best.y;
    a.walking = a.role === 'walk';
    a.arrive = t + dur * 1000;
    a.nextAt = a.arrive + 2000 + Math.random() * 3000; // tới nơi nghỉ 2–5 giây rồi đi tiếp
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
            if (walked && a.p.mood === 'khoe' && Math.random() < 0.3) hop(a);
        }
        if (moves(a) && !a.held && t >= a.nextAt) {
            move(a, t);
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

function freeze(a) {
    const el = els.get(a.id);
    if (el && moves(a) && !reduce.value) {
        const m = new DOMMatrixReadOnly(getComputedStyle(el).transform);
        a.dur = 0;
        a.tagDur = 0;
        a.x = m.m41 + a.box / 2;
        a.y = m.m42 + a.box;
    }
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
    if (!sel.value || !fine.value || panelEl.value?.contains(e.target) || e.target.closest?.('.zs-pet, .zs-tree')) return;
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
    transition: a.dur ? `transform ${a.dur}s linear` : 'none',
    zIndex: a.role === 'ghost' ? 900 + Math.round(a.y) : Math.round(a.y),
});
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

        <div ref="penEl" class="zs-pen" :style="{ height: `${penH}px` }" role="group" :aria-label="`Chuồng thú: ${pets.length} thú. Chạm vào thú để xem chi tiết.`">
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
                    <span class="zs-bob" :class="{ 'is-walk': a.walking }">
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
