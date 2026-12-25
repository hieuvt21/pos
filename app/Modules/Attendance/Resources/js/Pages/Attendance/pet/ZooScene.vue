<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import PetArt from './PetArt.vue';
import TreeArt from './TreeArt.vue';
import ZooDecor from './ZooDecor.vue';
import ZooInfo from './ZooInfo.vue';
import ZooToy from './ZooToy.vue';
import { BASE_VH, MAX_GROW, buildLand } from './zooLand';
import { zooNow } from './zooTime';
import './zoo.css';

/**
 * Cảnh Vườn thú (17/12/2026, đợt 13): một chuồng chung (cảnh quan ở zooLand.js). Mọi người nuôi cùng linh vật của tháng,
 *   hoặc mỗi người một loài khi cài đặt "Nhân viên tự chọn".
 * - Thu gọn (25/12/2026, quyết định #164): cảnh một bố cục chung khung ảo 1200 × BASE_VH. Máy tính, máy tính bảng (≥ 768px) hiện cả cảnh,
 *   không cao quá cửa sổ (màn rất rộng thì thu lại, căn giữa). Điện thoại: cảnh là dải vuốt ngang cao 52% màn (320–460px), mở trang
 *   thì cuộn tới thú của mình (không có thì tới đài phun nước), nút "Thú của tôi", dòng "Vuốt ngang để xem cả vườn" (ẩn sau lần vuốt
 *   đầu, nhớ bằng localStorage) và thanh vị trí. Cỡ thú, đồ chơi theo tỉ lệ cảnh; đông thú thì cảnh cao thêm tối đa 10% (máy tính),
 *   hết chỗ thì vẽ thú nhỏ lại (không cao thêm nữa).
 * - Dải dưới cảnh: chậu cây may mắn của mọi người xếp 1 hàng (nhiều thì vuốt ngang, mờ hai mép), cây của mình viền xanh. Trước năm có cây: biển gỗ.
 * - Trứng nằm trong ổ rơm (mỗi ổ tối đa 2 trứng; hết chỗ thì mỗi ổ 1 trứng) ở chỗ đặt sẵn trên cỏ (thỉnh thoảng lắc). Thú khỏe / mệt đi lại (mệt đi chậm bằng nửa), ốm ngồi run, ngủ (ngày tiệm nghỉ)
 *   nằm yên có "Zzz", chết thì hồn bay chậm ở phần trên chuồng. Nhãn tên ngắn trên đầu (không lật theo hướng đi), thú của mình nhãn xanh,
 *   viền nhãn theo màu khung. Hai nhãn gần nhau thì nhãn con phía sau nâng lên (so le).
 * - Đồ chơi (quyết định #103): cầu trượt, máng nước, máng ăn, quả bóng, có chỗ đặt sẵn trên cỏ (zooLand). Thú khỏe / mệt
 *   thỉnh thoảng tự ra chơi (leo thang rồi trượt, cúi ăn, uống nước, đẩy bóng lăn). Chạm đồ chơi: thú của mình chạy ra chơi ngay,
 *   không có thú chơi được thì đồ chơi nảy nhẹ. Mỗi đồ chơi 1 thú (máng ở màn rộng 2 thú).
 * - Chạm / bấm thú hoặc cây: máy tính có chuột hiện khung nổi, điện thoại / máy tính bảng hiện khung trượt từ dưới lên. Thú đang xem thì đứng lại.
 * - Cảnh quan (25/12/2026, đợt 2; `zooLand.js`): đồi có cối xay gió, chòi, xích đu; luống hoa; quảng trường có đài phun nước;
 *   sông có 2 cầu, thuyền giấy, cá koi bơi, cá nhảy; dải cỏ dưới sông có đèn lồng, chuồng bồ câu; bướm, chim sẻ, gà con, ốc sên.
 *   Thú chỉ đi trên cỏ, lối, quảng trường, qua sông bằng cầu; hay tụ quanh đài phun nước. Không bấm được, luôn nằm dưới thú.
 * - Ngày / đêm theo giờ Việt Nam, Tết, Trung thu, ngày mưa (`zooTime.js`). Đêm: trời tối, đèn sáng, đom đóm, thú ngủ tại chỗ (chỉ là hình,
 *   không đổi trạng thái game). Quản trị thử được bằng ?gio=21:00, ?dip=tet / trungthu, ?mua=1 / cauvong.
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
    now: { type: String, default: null }, // giờ máy chủ lúc tải trang (ISO), để máy có đồng hồ sai vẫn đúng ngày / đêm
    canTry: { type: Boolean, default: false }, // quản trị: được thử ?gio=, ?dip=, ?mua=
});

/* ---------- Kích thước ---------- */
const TAG = 20; // cao nhãn tên
const TAG_MAX = 84;
const EDGE = 4; // cách mép cảnh
const SCALE = [1, 0.64, 0.82, 1]; // petArt tự thu nhỏ hình theo giai đoạn quanh điểm chân (60, 104) của khung 120
const FILL = 0.6; // thú (kể cả khoảng cách) chiếm tối đa 60% cỏ còn trống; hơn thì cảnh cao thêm (máy tính), rồi vẽ thú nhỏ lại

const wide = ref(false); // ≥ 768px: hiện cả cảnh; nhỏ hơn: dải vuốt ngang
const fine = ref(false); // có chuột: khung nổi; không: khung trượt
const reduce = ref(false); // giảm chuyển động
const crowded = computed(() => props.pets.length > 16);
const scale = ref(0.9); // px mỗi đơn vị khung ảo của cảnh

// Cỡ ô (vùng chạm) theo giai đoạn, theo tỉ lệ cảnh (đơn vị khung ảo), không nhỏ hơn / lớn hơn các mức dưới (px); `f` < 1: đông quá, vẽ nhỏ lại
const PET_V = [74, 70, 92, 118];
const PET_MIN = [46, 44, 56, 70];
const PET_MAX = [68, 64, 84, 108];
function boxOf(p, s = scale.value, f = 1) {
    const st = PET_V[p.stage] ? p.stage : 2;
    return Math.round(clamp(PET_V[st] * s * (crowded.value ? 0.88 : 1), PET_MIN[st], PET_MAX[st]) * f);
}
// Vẽ hình to hơn ô để phần thân (không tính khoảng trống trong khung vẽ) gần bằng ô; chân hình đặt ở đáy ô
function artOf(p, box) {
    const size = p.stage === 0 ? box * 1.68 : (box * 1.4) / SCALE[p.stage];
    return { size: Math.round(size), style: { left: `${(box - size) / 2}px`, top: `${box * 0.96 - (size * 104) / 120}px` } };
}
const TOP = { egg: 0.2, pet: 0.17 }; // đỉnh đầu hình (tỉ lệ ô tính từ trên) để đặt nhãn tên
const tagW = (s) => Math.min(TAG_MAX, 16 + 7 * (s?.length ?? 0)); // bề rộng nhãn ước lượng (chữ 12px đậm)

/* ---------- Cây may mắn ---------- */
// Một hàng dưới cảnh; nhiều cây hơn bề ngang thì vuốt ngang trong hàng (trang không bị tràn ngang), mờ mép bên còn cây
const treeItem = computed(() => (wide.value ? 84 : 72));
const treeSize = computed(() => (wide.value ? 64 : 56));
const treesEl = ref();
const treeFade = ref({ l: false, r: false });
function onTrees() {
    const el = treesEl.value;
    if (!el) return;
    treeFade.value = { l: el.scrollLeft > 4, r: el.scrollLeft + el.clientWidth < el.scrollWidth - 4 };
}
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
const stageEl = ref();
const scrollEl = ref();
const stageW = ref(0); // bề rộng chỗ đặt cảnh (px, trừ viền gỗ)
const stripH = ref(400); // điện thoại: chiều cao dải cảnh
const maxPenH = ref(2000); // máy tính: cảnh không cao quá cửa sổ trừ thanh trên, dòng tiêu đề
const penW = ref(0);
const penH = ref(440);
const nests = ref([]); // ổ rơm: { x, y, w, h }
const animals = ref([]);
const toys = ref([]);
const decor = ref({ movers: [] });
const land = ref(null); // { base, top, overlays }: lớp cảnh quan
let walk = null; // chỗ đứng được, đường đi (zooLand.js)
const els = new Map();
const setEl = (id) => (el) => (el ? els.set(id, el) : els.delete(id));

/* ---------- Giờ, dịp ---------- */
const loadedAt = Date.now();
const look = ref({ phase: 'day', fest: null, rain: false, rainDelay: 0 });
const night = computed(() => look.value.phase === 'night');
function tryParams() {
    if (!props.canTry || typeof window === 'undefined') return {};
    const q = new URLSearchParams(window.location.search);
    return { gio: q.get('gio') ?? undefined, dip: q.get('dip') ?? undefined, mua: q.get('mua') ?? undefined };
}
/** Đọc lại giờ; đổi buổi / dịp / mưa thì trả true (vẽ lại cảnh). */
function readLook() {
    const v = zooNow(props.now, loadedAt, tryParams());
    const o = look.value;
    if (o.phase === v.phase && o.fest === v.fest && o.rain === v.rain) return false;
    look.value = v;
    return true;
}

// Ban đêm thú ngủ tại chỗ (chỉ là hình, game không đổi)
const roleOf = (p) => (p.mood === 'chet' ? 'ghost' : p.stage === 0 ? 'egg' : night.value || p.mood === 'om' || p.mood === 'ngu' ? 'still' : 'walk');
const moodOf = (a) => (night.value && a.role === 'still' ? 'ngu' : a.p.mood);
const moves = (a) => a.role === 'walk' || a.role === 'ghost';
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));

function region(a) {
    const W = penW.value;
    const H = penH.value;
    const b = a.box;
    const head = TAG + b * 0.85 + 4; // đầu và nhãn tên không ra khỏi mép trên
    if (a.role === 'ghost') return { x0: EDGE + b / 2, x1: W - EDGE - b / 2, y0: head, y1: Math.max(head + 8, H * 0.42) };
    return { x0: EDGE + b / 2, x1: W - EDGE - b / 2, y0: Math.max(head, (walk?.top ?? 20) + 8), y1: H - 4 };
}
function inNest(x, y, b) {
    return nests.value.some((n) => x + b / 2 > n.x - 6 && x - b / 2 < n.x + n.w + 6 && y + 4 > n.y && y - b < n.y + n.h);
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

/** Đồ chơi theo tỉ lệ cảnh; chỗ đặt sẵn ở zooLand. `big` = ô thú lớn nhất (chừa chỗ cho đầu và nhãn tên khi thú đứng trên cầu trượt, sau máng nước). */
function makeToys(big, k) {
    const s = { slide: Math.round(clamp(124 * k, 64, 140)), trough: Math.round(clamp(112 * k, 60, 124)), troughH: Math.round(clamp(43 * k, 26, 46)), ball: Math.round(clamp(38 * k, 28, 38)) };
    const headroom = Math.round(big * (1 - TOP.pet)) + TAG + 4; // chân thú phải thấp hơn mức này
    const toy = (key, o) => ({ key, ...TOY[key], slots: Array(o.cap ?? 1).fill(null), dur: 0, rot: 0, bounce: false, x: 0, y: 0, ...o });
    const slideH = Math.round((s.slide * 136) / 160);
    const cap = k >= 0.75 ? 2 : 1;
    return [
        toy('slide', { w: s.slide, h: slideH, minY: headroom - Math.round((slideH * SLIDE.top[1]) / 136) }),
        toy('water', { w: s.trough, h: s.troughH, cap, minY: headroom - Math.round(s.troughH * 0.58) }),
        toy('food', { w: s.trough, h: s.troughH, cap }),
        toy('ball', { w: s.ball, h: s.ball }),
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

/** Cỡ thú, ổ trứng, đồ chơi cho cảnh rộng W px (tỉ lệ s), thú nhân `f`, mỗi ổ tối đa `per` trứng. */
function prepare(list, s, f, per = 2) {
    for (const a of list) {
        a.box = boxOf(a.p, s, f);
        a.art = artOf(a.p, a.box);
    }
    const eggs = list.filter((a) => a.role === 'egg');
    const ground = list.filter((a) => a.role === 'walk' || a.role === 'still');
    // Ổ rơm tối đa `per` trứng, ô rộng vừa nhãn tên; không có chỗ thì xếp sát hơn, rồi vẽ trứng nhỏ lại
    const nestItems = [];
    for (let i = 0; i < eggs.length; i += per) {
        const g = eggs.slice(i, i + per);
        const eb = g[0].box;
        const label = Math.max(...g.map((e) => tagW(e.p.short)));
        const mk = (cellW, k = 1) => ({ w: g.length * cellW + 16, h: Math.round(eb * k) + TAG + 16, cellW, k });
        const alts = [mk(Math.max(eb + 12, label + 6)), mk(Math.max(eb + 4, label)), mk(Math.max(Math.round(eb * 0.85) + 4, label), 0.85)];
        nestItems.push({ key: `nest${i / per}`, spot: 'nest', n: i / per, w: alts[0].w, h: alts[0].h, alts, group: g });
    }
    const big = ground.length ? Math.max(...ground.map((a) => a.box)) : boxOf({ stage: 1 }, s, f);
    const gear = list.length ? makeToys(big, s) : [];
    // Ổ đầu tiên đặt trước (chỗ tốt nhất), rồi đồ chơi ở chỗ của chúng, rồi các ổ còn lại vào chỗ trống
    const toyItems = gear.map((t) => (t.key === 'ball' ? { key: 'ball', w: t.w + 60, h: t.h + 12 } : { key: t.key, w: t.w, h: t.h, minY: t.minY }));
    const items = [...nestItems.slice(0, 1), ...toyItems, ...nestItems.slice(1)];
    const need = ground.reduce((sum, a) => sum + (a.box + 14) ** 2 * 1.15, 0) / FILL;
    return { eggs, ground, nestItems, gear, items, need };
}
/** Bề rộng, chiều cao cảnh (px) cho khung ảo cao `vh`. */
function dims(vh) {
    if (!wide.value) {
        const H = stripH.value;
        return { W: Math.round((H * 1200) / vh), H };
    }
    let W = stageW.value;
    if ((W * vh) / 1200 > maxPenH.value) W = Math.floor((maxPenH.value * 1200) / vh);
    return { W, H: Math.round((W * vh) / 1200) };
}

function layout() {
    if (!stageW.value) return;
    const sc = scrollEl.value;
    if (scrolled && sc && penW.value) keepAt = (sc.scrollLeft + sc.clientWidth / 2) / penW.value; // vẽ lại thì giữ chỗ đang xem
    const list = props.pets.map((p, i) => ({ id: p.user_id, i, p, role: roleOf(p), box: 0, art: null, x: 0, y: 0, dur: 0, flip: i % 2 === 1, walking: false, hop: false, held: false, lift: false, tagDur: 0, tagEase: 'ease', ease: 'linear', nextAt: 0, arrive: 0, play: null, act: '', z: 0 }));

    // Cảnh không cao thêm vì đồ chơi / ổ trứng. Đông thú: máy tính cho cao thêm tối đa 10%, còn thiếu cỏ thì vẽ thú nhỏ lại (không dưới 72%)
    let vh = BASE_VH;
    let f = 1;
    let d = dims(vh);
    let prep = prepare(list, d.W / 1200, f);
    let L = buildLand({ W: d.W, vh, items: prep.items, look: look.value, draw: false });
    if (prep.need > L.free && wide.value) {
        vh = Math.min(Math.round(BASE_VH * (1 + MAX_GROW)), BASE_VH + Math.ceil((prep.need - L.free) / (d.W * 0.8) / (d.W / 1200)));
        d = dims(vh);
        prep = prepare(list, d.W / 1200, f);
        L = buildLand({ W: d.W, vh, items: prep.items, look: look.value, draw: false });
    }
    for (let k = 0; k < 2 && prep.need > L.free; k++) {
        f = Math.max(0.72, f * Math.sqrt(L.free / prep.need));
        prep = prepare(list, d.W / 1200, f);
        L = buildLand({ W: d.W, vh, items: prep.items, look: look.value, draw: false });
        if (f <= 0.72) break;
    }
    // Ổ 2 trứng không còn chỗ trống: chia ra ổ 1 trứng (nhỏ, dễ tìm chỗ hơn)
    if (prep.nestItems.some((n) => L.placed[n.key]?.forced)) prep = prepare(list, d.W / 1200, f, 1);
    L = buildLand({ W: d.W, vh, items: prep.items, look: look.value });
    const { W, H } = { W: d.W, H: L.H };
    const { ground, nestItems, gear } = prep;
    const ghosts = list.filter((a) => a.role === 'ghost');
    scale.value = W / 1200;
    walk = L.walk;
    penW.value = W;
    penH.value = H;
    nests.value = nestItems.map((it) => {
        const r = L.placed[it.key];
        const a = it.alts[r.alt ?? 0];
        it.group.forEach((e, c) => {
            if (a.k !== 1) {
                e.box = Math.round(e.box * a.k);
                e.art = artOf(e.p, e.box);
            }
            e.x = r.x + 8 + c * a.cellW + a.cellW / 2;
            e.y = r.y + r.h - 8;
        });
        return { x: r.x, y: r.y, w: r.w, h: r.h };
    });
    for (const t of gear) {
        const r = L.placed[t.key];
        if (!r) continue;
        if (t.key === 'ball') Object.assign(t, { x: r.x + r.w / 2, y: r.y + r.h - 6 });
        else Object.assign(t, { x: r.x, y: r.y });
    }
    toys.value = gear.filter((t) => L.placed[t.key]);
    land.value = { base: L.base, top: L.top, overlays: L.overlays };
    decor.value = { movers: L.movers };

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
                    const cx = clamp(x, r.x0, r.x1);
                    if (!inNest(cx, y, big) && !hitsToy(cx, y, big) && !walk.blocked(cx, y)) cells.push({ x: cx, y });
                }
            }
            if (cells.length < ground.length) cols++;
        }
        ground.forEach((a, i) => {
            let c = cells[i];
            for (let k = 0; !c && k < 300; k++) {
                const q = { x: r.x0 + Math.random() * aw, y: r.y0 + Math.random() * ah };
                if (!walk.blocked(q.x, q.y) && !inNest(q.x, q.y, a.box)) c = q;
            }
            c ??= { x: r.x0 + Math.random() * aw, y: r.y1 };
            a.x = c.x;
            a.y = walk.blocked(c.x, c.y + a.box * 0.15) ? c.y : clamp(c.y + a.box * 0.15, r.y0, r.y1);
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
    if (!wide.value) nextTick(() => (scrolled ? keepScroll() : toMine(false)));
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
    for (let k = 0; k < 16; k++) {
        let x;
        let y;
        if (a.role !== 'ghost' && k < 4 && Math.random() < 0.2) ({ x, y } = walk.nearFountain(Math.random)); // hay tụ quanh đài phun nước
        else {
            const ang = Math.random() * Math.PI * 2;
            const d = 30 + Math.random() * (maxR - 30);
            x = a.x + Math.cos(ang) * d;
            y = a.y + Math.sin(ang) * d * 0.6;
        }
        x = clamp(x, r.x0, r.x1);
        y = clamp(y, r.y0, r.y1);
        if (Math.abs(x - a.x) + Math.abs(y - a.y) < 20) continue;
        let path = [{ x, y }];
        if (a.role !== 'ghost') {
            if (inNest(x, y, a.box) || hitsToy(x, y, a.box)) continue;
            path = walk.route(a.x, a.y, x, y); // qua sông thì đi qua cầu
            if (!path || (path.length > 1 && Math.random() < 0.5)) continue;
        }
        let score = Infinity;
        for (const b of animals.value) {
            if (b !== a) score = Math.min(score, Math.hypot(b.x - x, (b.y - y) * 1.3) - ((a.box + b.box) / 2) * 0.95);
        }
        if (score >= 0) ok.push({ x, y, path }); // đủ xa các con khác (tính theo đích đang đi tới của chúng)
        if (score > bestScore) {
            bestScore = score;
            best = { x, y, path };
        }
    }
    if (ok.length) best = ok[Math.floor(Math.random() * ok.length)];
    else if (bestScore < -a.box * 0.2) best = null; // chật quá: đứng yên chờ lượt sau
    if (!best) {
        a.nextAt = t + 1500 + Math.random() * 1500;
        return;
    }
    a.z = 0;
    const [first, ...rest] = best.path;
    go(a, first.x, first.y, t, { min: rest.length ? 0.3 : 0.8, walking: a.role === 'walk' });
    a.route = rest;
    a.nextAt = rest.length ? a.arrive : a.arrive + 2000 + Math.random() * 3000; // tới nơi nghỉ 2–5 giây rồi đi tiếp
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
        if (walk.route(toy.x, toy.y, to.x, to.y)?.length !== 1 || walk.blocked(clamp(x, r.x0, r.x1), toy.y - 2)) continue; // bóng không lăn xuống nước, luống hoa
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
    const path = walk.route(a.x, a.y, at.x, at.y, fast); // được gọi thì được vòng qua luống hoa, nhà
    if (!path) return false;
    toy.slots[slot] = a.id;
    a.act = fast ? 'run' : '';
    a.z = 0;
    a.route = null;
    const [first, ...via] = path;
    go(a, first.x, first.y, t, { speed: speedOf(a) * (fast ? 3.4 : 1.2), max: fast ? 2.5 : 12 }); // được gọi thì tới nơi trong 2,5 giây
    a.play = { key: toy.key, slot, step: 'go', until: a.arrive, to: at.to, left, fast, via };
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
    if (pl.step === 'go' && pl.via?.length) {
        // Đang đi qua cầu tới đồ chơi
        const q = pl.via.shift();
        go(a, q.x, q.y, t, { speed: speedOf(a) * (pl.fast ? 3.4 : 1.2), max: pl.fast ? 2.5 : 12 });
        pl.until = a.arrive;
        return;
    }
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
const sayTop = ref(0); // lời nhắn hiện sát đồ chơi vừa chạm, giữa phần cảnh đang thấy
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
    if (me.role !== 'walk') return tell(`${me.p.pet_name} của bạn ${me.p.stage === 0 ? 'còn trong trứng' : WHY[me.p.mood] ?? 'đang ngủ'}, chưa ra chơi được.`, toy);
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
        if (a.route?.length && !a.play) {
            // Đi tiếp chặng sau (qua cầu)
            if (!a.held && t >= a.arrive) {
                const q = a.route.shift();
                go(a, q.x, q.y, t, { min: 0.3, walking: a.role === 'walk' });
                a.nextAt = a.route.length ? a.arrive : a.arrive + 2000 + Math.random() * 3000;
                moved = true;
            }
        } else if (a.play) {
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
    a.route = null;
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

/* ---------- Điện thoại: dải vuốt ngang ---------- */
const SWIPE_KEY = 'pos.zoo.swiped';
const swiped = ref(true); // đã vuốt lần nào chưa (ẩn dòng hướng dẫn)
const bar = ref({ w: 100, l: 0 }); // thanh vị trí: phần đang thấy (%)
let scrolled = false; // đã cuộn tới thú của mình lần đầu
let keepAt = 0.5; // vẽ lại cảnh (đổi buổi, đổi cỡ) thì giữ chỗ đang xem (tỉ lệ bề ngang)
let touchAt = 0;
const mine = computed(() => animals.value.find((a) => a.p.me) ?? null);
function onBar() {
    const el = scrollEl.value;
    if (!el || !penW.value) return;
    bar.value = { w: Math.min(100, (100 * el.clientWidth) / penW.value), l: (100 * el.scrollLeft) / penW.value };
}
function onScroll() {
    onBar();
    const byHand = Date.now() - touchAt < 1500;
    if (byHand && sel.value && fine.value) close(); // khung nổi không trôi theo dải
    if (!swiped.value && byHand) {
        swiped.value = true;
        try {
            localStorage.setItem(SWIPE_KEY, '1');
        } catch {
            /* trình duyệt chặn lưu: lần sau vẫn hiện dòng hướng dẫn */
        }
    }
}
const onTouch = () => (touchAt = Date.now());
/** Cuộn dải để thú của mình (không có thì đài phun nước) ở giữa. */
function toMine(smooth = true) {
    const el = scrollEl.value;
    if (!el || wide.value) return;
    const me = mine.value;
    if (me) syncPos(me);
    const x = me ? me.x : 640 * scale.value;
    el.scrollTo({ left: clamp(x - el.clientWidth / 2, 0, Math.max(0, penW.value - el.clientWidth)), behavior: smooth && !reduce.value ? 'smooth' : 'auto' });
    scrolled = true;
    if (smooth && me && me.role === 'walk' && !reduce.value) hop(me);
    nextTick(onBar);
}
function keepScroll() {
    const el = scrollEl.value;
    if (!el) return;
    el.scrollLeft = keepAt * penW.value - el.clientWidth / 2;
    onBar();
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
let clock = null;
/** Chiều cao dải điện thoại / giới hạn chiều cao cảnh máy tính theo cửa sổ. Trả true nếu đổi đáng kể. */
let winH = 0;
function measure() {
    const h = window.innerHeight;
    // Điện thoại: thanh địa chỉ ẩn / hiện làm cửa sổ đổi chút ít, chỉ tính lại khi xoay máy (đổi > 15%)
    if (winH && !wide.value && Math.abs(h - winH) < winH * 0.15) return false;
    winH = h;
    const strip = Math.round(clamp(h * 0.52, 320, 460));
    const top = (stageEl.value?.getBoundingClientRect().top ?? 140) + window.scrollY;
    const max = Math.max(300, Math.round(h - top - 8));
    const changed = strip !== stripH.value || Math.abs(max - maxPenH.value) > 4;
    stripH.value = strip;
    maxPenH.value = max;
    return changed;
}
function onResize() {
    if (measure()) {
        close();
        layout();
    }
}
onMounted(() => {
    readLook();
    try {
        swiped.value = localStorage.getItem(SWIPE_KEY) === '1';
    } catch {
        swiped.value = false;
    }
    clock = setInterval(() => readLook() && layout(), 60000); // sang buổi khác (ngày / đêm), dịp khác thì vẽ lại
    watchMq('(min-width: 768px)', wide, () => {
        winH = 0;
        measure();
        layout();
    });
    measure();
    window.addEventListener('resize', onResize);
    watchMq('(hover: hover) and (pointer: fine)', fine, () => close());
    watchMq('(prefers-reduced-motion: reduce)', reduce, layout);
    visible.value = !document.hidden;
    document.addEventListener('visibilitychange', onVis);
    document.addEventListener('pointerdown', onDocDown);
    document.addEventListener('keydown', onKey);
    ro = new ResizeObserver(() => {
        const w = Math.max(0, (stageEl.value?.clientWidth ?? 0) - 12); // trừ viền gỗ hai bên
        if (Math.abs(w - stageW.value) > 2) {
            stageW.value = w;
            close();
            layout();
        }
        onTrees();
    });
    ro.observe(stageEl.value);
    io = new IntersectionObserver(([e]) => (inView.value = e.isIntersecting));
    io.observe(penEl.value);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    clearInterval(clock);
    clearTimeout(sayTimer);
    timer = null;
    ro?.disconnect();
    io?.disconnect();
    for (const [mq, fn] of mqs) mq.removeEventListener('change', fn);
    window.removeEventListener('resize', onResize);
    document.removeEventListener('visibilitychange', onVis);
    document.removeEventListener('pointerdown', onDocDown);
    document.removeEventListener('keydown', onKey);
});
watch(paused, start);
watch(() => props.pets, layout);
watch(() => props.trees, () => nextTick(onTrees));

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
const sheetOpen = computed({
    get: () => !!sel.value && !fine.value,
    set: (v) => !v && close(),
});
</script>

<template>
    <div ref="wrapEl" class="zs" :class="[`is-${look.phase}`, { 'is-paused': paused, 'is-wide': wide, 'is-narrow': !wide, 'is-still': reduce }]">
        <!-- Cảnh: máy tính hiện cả cảnh; điện thoại là dải vuốt ngang (viền gỗ đứng yên, cảnh trượt bên trong) -->
        <div ref="stageEl" class="zs-stage">
            <div ref="scrollEl" class="zs-scroll" @scroll.passive="onScroll" @touchstart.passive="onTouch" @pointerdown="onTouch" @wheel.passive="onTouch">
                <div ref="penEl" class="zs-pen" :style="{ width: `${penW}px`, height: `${penH}px` }" role="group" :aria-label="`Chuồng thú: ${pets.length} thú. Chạm vào thú để xem chi tiết, chạm vào đồ chơi để gọi thú của bạn ra chơi.`">
                    <!-- Cảnh quan: lớp tĩnh vẽ một lần (zooLand.js), các ô chuyển động bằng CSS; không bấm được, luôn dưới thú -->
                    <div v-if="land" class="zl-layer is-base" aria-hidden="true" v-html="land.base" />
                    <div v-for="(n, i) in nests" :key="`nest${i}`" class="zs-nest" :style="{ left: `${n.x}px`, top: `${n.y}px`, width: `${n.w}px`, height: `${n.h}px` }" aria-hidden="true" />
                    <span v-for="(o, i) in land?.overlays" :key="`o${i}`" class="zl-o" :class="o.cls" :style="o.style" aria-hidden="true" v-html="o.svg" />
                    <div v-if="land" class="zl-layer is-top" aria-hidden="true" v-html="land.top" />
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
                                    :mood="moodOf(a)"
                                    :balloons="!!a.p.birthday && a.p.mood !== 'chet'"
                                    :size="a.art.size"
                                    :style="a.art.style"
                                    :jump="a.hop"
                                    :still="reduce"
                                    :delay="delay(a.i)"
                                    decorative
                                />
                            </span>
                        </span>
                        <span v-if="moodOf(a) === 'ngu'" class="zs-zzz" aria-hidden="true">z<b>z</b><i>Z</i></span>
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

                    <div v-if="look.phase !== 'day'" class="zl-tint" :class="`is-${look.phase}`" aria-hidden="true" />
                    <p v-if="!pets.length" class="zs-empty">Chưa có ai nuôi thú tháng này.</p>
                </div>
            </div>
            <button v-if="!wide && mine" type="button" class="zs-mine" @click="toMine()"><i class="pi pi-map-marker" aria-hidden="true" /> Thú của tôi</button>
            <p class="zs-say" :style="{ top: `${sayTop}px` }" role="status">{{ say }}</p>
        </div>

        <!-- Điện thoại: hướng dẫn vuốt (ẩn sau lần vuốt đầu tiên), thanh vị trí -->
        <div v-if="!wide" class="zs-swipe">
            <p v-if="!swiped" class="zs-swipe-hint"><i class="pi pi-chevron-left" aria-hidden="true" /> Vuốt ngang để xem cả vườn <i class="pi pi-chevron-right" aria-hidden="true" /></p>
            <span class="zs-bar" aria-hidden="true"><span :style="{ width: `${bar.w}%`, left: `${bar.l}%` }" /></span>
        </div>

        <!-- Cây may mắn: một hàng dưới cảnh -->
        <div v-if="treeOn" class="zs-grove">
            <p v-if="trees.length" class="zs-grove-title">
                <i class="pi pi-sun" aria-hidden="true" /> Cây may mắn {{ treeYear }} · {{ sharedTree ? `cả tiệm trồng ${sharedTree.toLowerCase()}` : 'mỗi người một cây' }}
            </p>
            <ul v-if="trees.length" ref="treesEl" class="zs-trees" :class="{ 'is-fade-l': treeFade.l, 'is-fade-r': treeFade.r }" aria-label="Cây may mắn của mọi người" @scroll.passive="onTrees">
                <li v-for="(t, i) in trees" :key="t.user_id">
                    <button
                        type="button"
                        class="zs-tree"
                        :class="{ 'is-sel': sel?.id === `tree-${t.user_id}`, 'is-me': t.me }"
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
