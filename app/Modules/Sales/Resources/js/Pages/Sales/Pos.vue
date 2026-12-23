<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import DatePicker from 'primevue/datepicker';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import HelpTip from '@/Components/HelpTip.vue';
import TierBadge from '@/Components/TierBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { formatYmd } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import { xsrfFetch } from '@/utils/xsrfFetch';
import LayoutPicker from './Partials/LayoutPicker.vue';
import PosItems from './Partials/PosItems.vue';
import { KINDS, LAYOUTS, LAYOUT_KEY, fmtQty, kindOf, readStore, writeStore } from './pos';
import './sales.css';

/**
 * Trang Bán hàng. Trái: chọn hàng. Phải: khách, đơn hàng, thanh toán ngay trên màn (không hộp thoại).
 * Bốn mẫu giao diện (thẻ ảnh, danh sách gọn, ba cột, quét mã): cùng một mã, khác nhau ở `data-layout` và sales.css.
 * Mẫu chung và các mặc định đặt ở Cài đặt bán hàng; máy này có thể dùng mẫu riêng (nút Mẫu giao diện).
 * Mọi con số tiền lấy từ server (`pos.quote`), màn hình không tự tính giá hay giảm giá, nên số hiện ra luôn đúng số
 * hóa đơn sẽ chốt. Khi bấm Thanh toán, gửi kèm tổng tiền đang hiện (`expected_total`).
 * Máy quét mã vạch dùng được bất cứ lúc nào, không cần bấm vào ô tìm kiếm (xem "Quét mã vạch toàn trang").
 */
const props = defineProps({
    staff: { type: Array, default: () => [] }, // [{ id, name }]
    paymentMethods: { type: Array, default: () => [] }, // [{ value, label }]
    priceLists: { type: Array, default: () => [] }, // [{ id, name, is_default }]
    canDiscount: { type: Boolean, default: false },
    canDebt: { type: Boolean, default: false },
    canBackdate: { type: Boolean, default: false },
    canViewSales: { type: Boolean, default: false },
    defaultImages: { type: Object, default: () => ({}) }, // ảnh mặc định theo loại (Cài đặt > Giao diện)
    defaultStaffId: { type: Number, default: null },
    lastSale: { type: Object, default: null },
    settings: { type: Object, required: true }, // Cài đặt bán hàng (SalesSettings::get)
    browseLimit: { type: Number, default: 60 },
    canSettings: { type: Boolean, default: false },
});

const toast = useToast();
const { on } = useFeatures(); // loại cửa hàng: bán lẻ không có combo / liệu trình và không chọn nhân viên bán
const { money, config } = useMoney();
const decimals = computed(() => Number(config.value.decimals) || 0);

const newKey = () => (globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);
const round3 = (n) => Math.round(n * 1000) / 1000;

async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}

async function postJson(url, body) {
    const res = await xsrfFetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const err = new Error(String(res.status));
        err.status = res.status;
        err.errors = null;
        if (res.status === 422 && data.errors) {
            err.errors = Object.fromEntries(Object.entries(data.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]));
        }
        throw err;
    }
    return data;
}

/* ---------- Mẫu giao diện: mẫu chung của cửa hàng, hoặc mẫu riêng của máy này ---------- */
const ownLayout = ref(readStore(LAYOUT_KEY, null));
const hasOwnLayout = computed(() => LAYOUTS.some((l) => l.value === ownLayout.value));
const layout = computed(() => (hasOwnLayout.value ? ownLayout.value : props.settings.layout));
const layoutOpen = ref(false);
function chooseLayout(value) {
    ownLayout.value = value;
    writeStore(LAYOUT_KEY, value);
}

// Ảnh riêng của mặt hàng, không có thì ảnh mặc định của loại, không có nữa thì biểu tượng
const imageOf = (item) => item.image_url || props.defaultImages?.[item.kind || kindOf(item)] || null;

/* ---------- Nhân viên bán: một người cho cả đơn (nhớ lựa chọn lần cuối) ----------
 * Tắt Hoa hồng nhân viên thì không có ô này: server ghi người đang đăng nhập là người bán. */
const STAFF_KEY = 'pos.sales.staff';
const staffOptions = computed(() => props.staff.map((s) => ({ value: s.id, label: s.name })));
const validStaff = (id) => (props.staff.some((s) => s.id === id) ? id : null);
const soldBy = ref(on('commission') ? (validStaff(readStore(STAFF_KEY, null)) ?? validStaff(props.defaultStaffId) ?? props.staff[0]?.id ?? null) : props.defaultStaffId);
watch(soldBy, (id) => id && on('commission') && writeStore(STAFF_KEY, id));

/* ---------- Đơn hàng ---------- */
const cart = ref([]);
const customer = ref(null);
const applyTier = ref(true);
const invDiscount = reactive({ type: 'amount', value: null });
const invDiscountOpen = ref(false);
const note = ref('');
const noteOpen = ref(false);
const DISCOUNT_TYPES = [
    { value: 'amount', label: '₫' },
    { value: 'percent', label: '%' },
];

function addItem(item, qty = 1) {
    if (item.price === null || item.price === undefined) {
        toast.add({ severity: 'warn', summary: `«${item.name}» chưa có giá bán.`, life: 2500 });
        return;
    }
    const same = item.type === 'package' ? null : cart.value.find((l) => l.type === item.type && l.id === item.id);
    if (same) {
        same.qty = round3((same.qty || 0) + qty);
        return;
    }
    cart.value.push({
        key: newKey(),
        type: item.type,
        kind: kindOf(item),
        id: item.id,
        code: item.code,
        name: item.name,
        unit: item.unit ?? null,
        image_url: item.image_url ?? null,
        validity_label: item.validity_label ?? null, // gói: "1 tháng" / "30 ngày" / null (không hạn)
        allow_decimal: !!item.allow_decimal,
        price: item.price,
        qty: item.type === 'package' ? 1 : qty,
        discount_type: 'amount',
        discount_value: null,
        price_list_id: item.default_price_list_id ?? null,
        qty_pricing: !!item.qty_pricing,
        tiers: item.tiers ?? [],
        prices: item.prices ?? [],
        default_price_list_id: item.default_price_list_id ?? null,
        track_stock: !!item.track_stock,
        on_hand: item.on_hand ?? null,
        open: false,
    });
}
const removeLine = (i) => cart.value.splice(i, 1);
// Hiện mặt hàng chọn sau lên đầu danh sách; dữ liệu gửi server (và hóa đơn in) vẫn theo thứ tự chọn
const orderView = computed(() => cart.value.map((line, i) => ({ line, i })).reverse());

// Số lượng đang có trong đơn của một mặt hàng (gói: số dòng)
const inCart = computed(() => {
    const map = new Map();
    cart.value.forEach((l) => {
        const k = `${l.type}:${l.id}`;
        map.set(k, round3((map.get(k) || 0) + (l.qty || 0)));
    });
    return map;
});

function resetCart() {
    cart.value = [];
    customer.value = null;
    custQuery.value = '';
    applyTier.value = true;
    invDiscount.type = 'amount';
    invDiscount.value = null;
    invDiscountOpen.value = false;
    note.value = '';
    noteOpen.value = false;
    soldAt.value = null;
    quote.value = null;
    errors.value = {};
    resetPayment();
}

// Gợi ý giá theo số lượng: mức cao nhất mà số lượng đã đạt và chưa được áp dụng
function tierFor(line) {
    if (!line.qty_pricing || !line.tiers.length) return null;
    const hit = line.tiers.filter((t) => t.min_qty <= (line.qty || 0)).sort((a, b) => b.min_qty - a.min_qty)[0];
    return hit && line.price_list_id !== hit.price_list_id ? hit : null;
}

// Bảng giá chọn được cho một dòng sản phẩm (chỉ bảng giá đang dùng và có giá cho sản phẩm này)
const listName = computed(() => new Map(props.priceLists.map((l) => [l.id, l.name])));
function priceOptions(line) {
    if (line.type !== 'product') return [];
    return line.prices
        .filter((p) => listName.value.has(p.price_list_id))
        .map((p) => ({
            value: p.price_list_id,
            label: `${listName.value.get(p.price_list_id)} · ${money(p.price)}${p.min_qty && line.qty_pricing ? ` (từ ${p.min_qty})` : ''}`,
            isDefault: p.price_list_id === line.default_price_list_id,
        }))
        .sort((a, b) => Number(b.isDefault) - Number(a.isDefault));
}

/* ---------- Tìm hàng ---------- */
const query = ref('');
const results = ref([]);
const resultsKey = ref(null); // từ khóa của kết quả đang hiện (mẫu Quét mã chỉ mở danh sách khi đã có kết quả đúng từ khóa)
const loading = ref(false);
const searchEl = ref(null); // ô tìm ở cột chọn hàng
const scanEl = ref(null); // ô tìm ở mẫu Quét mã (trên đơn hàng)
const TABS = [
    { value: 'all', label: 'Tất cả' },
    { value: 'product', label: 'Sản phẩm' },
    { value: 'service', label: 'Dịch vụ' },
    ...(on('packages') ? [{ value: 'combo', label: 'Combo' }, { value: 'course', label: 'Liệu trình' }] : []),
];
const tab = ref(TABS.some((t) => t.value === props.settings.default_tab) ? props.settings.default_tab : 'all');
const ALL_HINT = { recent: 'Vừa bán gần đây', best: 'Bán chạy 30 ngày qua' };
const allHint = computed(() => (tab.value === 'all' && !query.value.trim() ? ALL_HINT[props.settings.sort] : null));
const emptyText = computed(() => {
    const base = query.value.trim() ? 'Không có mặt hàng nào khớp với từ khóa.' : 'Không có mặt hàng nào.';
    return props.settings.show_out_of_stock ? base : `${base} Sản phẩm hết hàng đang được ẩn.`;
});
const moreHint = computed(() => !query.value.trim() && results.value.length >= props.browseLimit);
let searchSeq = 0;
let searchTimer = null;

async function runSearch() {
    const seq = ++searchSeq;
    const term = query.value.trim();
    loading.value = true;
    try {
        const rows = await getJson(route('pos.lookup', { q: term, type: searchType.value }));
        if (seq === searchSeq) results.value = rows;
        if (seq === searchSeq) resultsKey.value = term;
    } catch {
        if (seq === searchSeq) results.value = [];
    } finally {
        if (seq === searchSeq) loading.value = false;
    }
}
watch([query, tab], () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 200);
});

// Thử khớp đúng mã vạch / mã sản phẩm. Trả true nếu đã thêm vào đơn.
async function scanCode(code) {
    try {
        const r = await getJson(route('pos.scan', { code }));
        if (r.found) {
            addItem(r.item);
            if (props.settings.beep) beep();
            return true;
        }
    } catch {
        // bỏ qua, xử lý ở nơi gọi
    }
    return false;
}

// Enter trong ô tìm kiếm: thử mã trước, rồi mới theo kết quả tìm kiếm
async function onSearchEnter() {
    const code = query.value.trim();
    if (!code) return;
    if (await scanCode(code)) {
        query.value = '';
        return;
    }
    if (results.value.length === 1) {
        addItem(results.value[0]);
        query.value = '';
    } else {
        toast.add({ severity: 'warn', summary: results.value.length ? 'Có nhiều kết quả, hãy chọn một mặt hàng.' : `Không thấy mặt hàng «${code}».`, life: 2500 });
    }
}
const focusSearch = () => (scanDesk.value || (layout.value === 'scan' && view.value === 'order') ? scanEl : searchEl).value?.$el?.focus();

/* Mẫu Quét mã: gõ tên thì kết quả hiện ngay dưới ô tìm; nút Chọn hàng mở cả danh sách trong hộp thoại */
const pickOpen = ref(false);
const dropOpen = computed(() => layout.value === 'scan' && !pickOpen.value && !!query.value.trim() && resultsKey.value === query.value.trim());
function addFromDrop(item) {
    addItem(item);
    query.value = '';
    if (!isNarrow.value) nextTick(focusSearch);
}
function openPicker() {
    query.value = '';
    pickOpen.value = true;
}
watch(pickOpen, () => {
    query.value = '';
    runSearch();
});

// Tiếng bíp ngắn khi quét được hàng (không có âm thanh thì bỏ qua)
let audioCtx = null;
function beep() {
    try {
        audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.frequency.value = 1200;
        gain.gain.value = 0.05;
        osc.connect(gain).connect(audioCtx.destination);
        osc.start();
        osc.stop(audioCtx.currentTime + 0.08);
    } catch {
        // trình duyệt không hỗ trợ
    }
}

/* ---------- Quét mã vạch toàn trang ----------
 * Máy quét gõ rất nhanh (dưới ~50ms mỗi ký tự) rồi nhấn Enter. Khi con trỏ KHÔNG nằm trong ô nhập,
 * gom các ký tự gõ nhanh lại; gặp Enter mà đủ 3 ký tự trở lên thì coi là mã vạch và thêm vào đơn.
 * Đang gõ trong ô nhập khác (tiền khách đưa, ghi chú...) thì bỏ qua để không nhập lẫn.
 */
const SCAN_GAP_MS = 50;
let scanBuf = '';
let scanLast = 0;
const isEditable = (el) => !!el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));

function onScanKey(e) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    if (isEditable(e.target)) return; // ô tìm kiếm tự xử lý Enter; ô khác thì không can thiệp
    const now = performance.now();
    if (now - scanLast > SCAN_GAP_MS) scanBuf = '';
    scanLast = now;

    if (e.key === 'Enter') {
        if (scanBuf.length >= 3) {
            e.preventDefault(); // không để Enter "bấm" nút đang được chọn
            e.stopPropagation();
            const code = scanBuf;
            scanBuf = '';
            onGlobalScan(code);
        }
        return;
    }
    if (e.key.length === 1) scanBuf += e.key;
}

async function onGlobalScan(code) {
    if (doneOpen.value) doneOpen.value = false;
    if (await scanCode(code)) {
        if (isNarrow.value) view.value = 'order';
        return;
    }
    toast.add({ severity: 'warn', summary: `Không thấy mặt hàng có mã «${code}».`, life: 2500 });
}

/* ---------- Khách hàng ---------- */
const custQuery = ref('');
const custSuggestions = ref([]);
let custSeq = 0;
async function searchCustomers(e) {
    const seq = ++custSeq;
    const term = (e.query ?? '').trim();
    if (!term) {
        custSuggestions.value = [];
        return;
    }
    try {
        const rows = await getJson(route('pos.customers', { q: term }));
        if (seq === custSeq) custSuggestions.value = rows;
    } catch {
        if (seq === custSeq) custSuggestions.value = [];
    }
}

// Hồ sơ khách: thông tin, gói đang có, hóa đơn gần đây (một lần gọi khi chọn khách)
const profile = ref(null);
const pkgExpiringSoon = computed(() => (profile.value?.packages ?? []).filter((p) => p.status === 'active' && p.days_left !== null && p.days_left <= 7).length);
function pkgNote(p) {
    if (p.status === 'warranty') return p.warranty_left_days !== null ? `bảo hành còn ${p.warranty_left_days} ngày` : p.status_label;
    const parts = [];
    if (p.days_left === null) parts.push('không hạn');
    else if (p.days_left === 0) parts.push('hết hạn hôm nay');
    else parts.push(`hạn đến ${formatYmd(p.expires_on)} (còn ${p.days_left} ngày)`);
    if (p.remaining !== null && p.remaining !== undefined) parts.push(`còn ${p.remaining} buổi`);
    return parts.join(' · ');
}
const profileLoading = ref(false);
let profileSeq = 0;
watch(
    () => customer.value?.id,
    async (id) => {
        const mine = ++profileSeq;
        profile.value = null;
        if (!id) return;
        profileLoading.value = true;
        try {
            const data = await getJson(route('pos.customer_profile', id));
            if (mine === profileSeq) profile.value = data;
        } catch {
            // không bắt buộc
        } finally {
            if (mine === profileSeq) profileLoading.value = false;
        }
    },
);
function pickCustomer(e) {
    customer.value = e.value;
    applyTier.value = true;
    custQuery.value = '';
}
const infoOpen = ref(false);
const historyOpen = ref(false);
const GENDER = { male: 'Nam', female: 'Nữ' };
const tierDiscount = computed(() => Number(customer.value?.tier?.discount) || 0);
const needCustomer = computed(() => !customer.value && cart.value.some((l) => l.type === 'package'));
const STATUS_LABEL = { partial_return: 'Trả một phần', returned: 'Đã trả hàng' };

/* ---------- Tính tiền ở server ---------- */
const quote = ref(null); // { customer, sold_by, lines[], totals }
const errors = ref({});
const stale = ref(false);
let quoteSeq = 0;
let quoteTimer = null;
let quotedSig = ''; // dữ liệu đã tính gần nhất, giống thì không hỏi server lại (ví dụ chỉ mở/đóng phần giảm giá)

const cartPayload = () => ({
    customer_id: customer.value?.id ?? null,
    sold_by: soldBy.value,
    apply_tier: applyTier.value,
    discount_type: invDiscount.type,
    discount_value: invDiscount.value || 0,
    lines: cart.value.map((l) => ({
        type: l.type,
        id: l.id,
        qty: l.qty || 0,
        price_list_id: l.price_list_id,
        discount_type: l.discount_type,
        discount_value: l.discount_value || 0,
    })),
});

function requestQuote() {
    clearTimeout(quoteTimer);
    if (!cart.value.length || !soldBy.value) {
        quote.value = null;
        errors.value = {};
        stale.value = false;
        return;
    }
    const sig = JSON.stringify(cartPayload());
    if (quote.value && sig === quotedSig && !Object.keys(errors.value).length) {
        stale.value = false;
        return;
    }
    stale.value = true;
    quoteTimer = setTimeout(async () => {
        const seq = ++quoteSeq;
        try {
            const data = await postJson(route('pos.quote'), cartPayload());
            if (seq !== quoteSeq) return;
            quotedSig = sig;
            quote.value = data;
            errors.value = {};
            stale.value = false;
        } catch (e) {
            if (seq !== quoteSeq) return;
            errors.value = e.errors ?? { general: 'Không tính được tiền. Vui lòng thử lại.' };
        }
    }, 250);
}
watch([cart, customer, applyTier, soldBy, invDiscount], requestQuote, { deep: true });

const totals = computed(() => quote.value?.totals ?? null);
const lineView = (i) => {
    const q = !stale.value ? quote.value?.lines?.[i] : null;
    const l = cart.value[i];
    return {
        unitPrice: q?.unit_price ?? l.price ?? 0,
        total: q ? q.line_total : (l.price ?? 0) * (l.qty || 0),
    };
};
const lineError = (i) =>
    errors.value[`lines.${i}.qty`] || errors.value[`lines.${i}.staff_id`] || errors.value[`lines.${i}.discount_value`] || errors.value[`lines.${i}.id`] || '';
const generalError = computed(() => {
    const e = errors.value;
    const key = ['general', 'lines', 'sold_by', 'customer_id', 'discount_value'].find((k) => e[k]);
    return key ? e[key] : '';
});
const hasErrors = computed(() => Object.keys(errors.value).length > 0);
const itemCount = computed(() => cart.value.reduce((s, l) => s + (l.type === 'product' && l.allow_decimal ? 1 : l.qty || 0), 0));
const total = computed(() => totals.value?.total ?? 0);
// Số để hiện: lúc server chưa trả lần đầu thì ước tính theo giá các dòng (hiện mờ) thay vì "0 ₫".
// Thanh toán vẫn chỉ dùng `total` của server (nút bị khóa khi đang tính).
const estimate = computed(() => cart.value.reduce((s, _l, i) => s + lineView(i).total, 0));
const shownSubtotal = computed(() => totals.value?.subtotal ?? estimate.value);
const shownTotal = computed(() => (totals.value ? total.value : estimate.value));

/* ---------- Thanh toán (ngay trên màn) ---------- */
const methodOptions = computed(() => props.paymentMethods.map((m) => ({ value: m.value, label: m.label })));
const payRows = ref([]);
const typed = reactive({}); // số đang gõ ở từng ô (InputNumber chỉ cập nhật v-model khi rời ô)
const touched = ref(false); // người dùng đã sửa số tiền: thôi tự lấy theo tổng tiền

function resetPayment() {
    const preferred = methodOptions.value.find((m) => m.value === props.settings.payment_method) ?? methodOptions.value[0];
    payRows.value = [{ key: newKey(), method: preferred?.value ?? 'cash', amount: 0 }];
    Object.keys(typed).forEach((k) => delete typed[k]);
    touched.value = false;
    submitErrors.value = {};
}
// Mặc định: số tiền khách trả = đủ hóa đơn (cho tới khi người dùng tự sửa)
watch(total, (t) => {
    if (!touched.value && payRows.value.length === 1) payRows.value[0].amount = t;
});

const rowAmount = (row) => Number(typed[row.key] ?? row.amount) || 0;
const paidSum = computed(() => payRows.value.reduce((s, r) => s + rowAmount(r), 0));
const change = computed(() => Math.max(0, paidSum.value - total.value));
const owed = computed(() => Math.max(0, total.value - paidSum.value));
const debtMessage = computed(() => {
    if (owed.value <= 0 || !cart.value.length) return '';
    if (!props.canDebt) return 'Số tiền thu chưa đủ và bạn không có quyền ghi nợ.';
    if (!customer.value) return 'Chọn khách hàng để ghi nợ phần còn thiếu.';
    return '';
});
const changeBlocked = computed(() => change.value > 0 && !payRows.value.some((r) => r.method === 'cash' && rowAmount(r) >= change.value));

function onAmountInput(row, e) {
    typed[row.key] = e.value;
    touched.value = true;
}
function setAmount(row, value) {
    row.amount = value;
    delete typed[row.key];
    touched.value = true;
}
// v-model của ô tiền (PrimeVue gửi khi rời ô): chỉ coi là "đã sửa" khi số thật sự đổi
function onAmountModel(row, v) {
    const value = v ?? 0;
    if (value !== row.amount) {
        row.amount = value;
        touched.value = true;
    }
    delete typed[row.key];
}
// Bấm vào ô tiền: bôi đen cả số để gõ số mới ngay, không phải xóa số cũ
function selectAll(e) {
    const el = e?.target;
    if (el?.select) setTimeout(() => el.select(), 0);
}
function onAmountBlur(row) {
    delete typed[row.key];
}
function addPayRow() {
    const used = payRows.value.map((r) => r.method);
    const next = methodOptions.value.find((m) => !used.includes(m.value))?.value ?? methodOptions.value[0]?.value;
    touched.value = true;
    payRows.value.push({ key: newKey(), method: next, amount: owed.value });
}
function removePayRow(i) {
    delete typed[payRows.value[i].key];
    payRows.value.splice(i, 1);
}

// Gợi ý mệnh giá. Đang gõ số nhỏ (vd 50) -> 50.000, 500.000 (chỉ mức hợp lý so với tổng đơn).
// Chưa gõ gì -> "Đủ" và các mức tiền chẵn ngay trên tổng tiền.
function suggestions(row) {
    const t = total.value;
    const v = Number(typed[row.key] ?? NaN);
    const out = [];
    if (Number.isFinite(v) && v > 0 && v < 1000) {
        const cap = Math.max(t * 5, 500000);
        [1000, 10000, 100000].forEach((m) => {
            const c = v * m;
            if (c >= 1000 && c <= cap) out.push(c);
        });
        return out;
    }
    if (row.method !== 'cash' || t <= 0) return out;
    [10000, 50000, 100000, 200000, 500000].forEach((step) => {
        const c = Math.ceil(t / step) * step;
        if (c > t && !out.includes(c) && out.length < 3) out.push(c);
    });
    return out.sort((a, b) => a - b);
}

/* ---------- Ngày giờ hóa đơn ---------- */
const soldAt = ref(null); // null = lúc thanh toán
const dateOpen = ref(false);
const datePick = ref(null);
const nowTick = ref(new Date());
let clock = null;
const fmtDateTime = (d) => d.toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' });
const soldAtText = computed(() => (soldAt.value ? fmtDateTime(soldAt.value) : `Hôm nay ${nowTick.value.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })}`));
function openDate() {
    datePick.value = soldAt.value ?? new Date();
    dateOpen.value = true;
}
function applyDate() {
    if (!datePick.value) return;
    const d = new Date(datePick.value);
    if (d.getTime() > Date.now()) {
        toast.add({ severity: 'warn', summary: 'Ngày giờ hóa đơn không được ở tương lai.', life: 2500 });
        return;
    }
    soldAt.value = Math.abs(Date.now() - d.getTime()) < 60000 ? null : d;
    dateOpen.value = false;
}
const pad = (n) => String(n).padStart(2, '0');
const localIso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

/* ---------- In hóa đơn sau khi thanh toán ---------- */
const PRINT_KEY = 'pos.sales.autoprint';
const autoPrint = ref(!!(readStore(PRINT_KEY, null) ?? props.settings.auto_print)); // máy chưa tự chỉnh: theo Cài đặt bán hàng
watch(autoPrint, (v) => writeStore(PRINT_KEY, v));

// In ngầm bằng khung ẩn ngay trong trang, trình duyệt không chặn như mở cửa sổ mới
function printInFrame(id) {
    document.getElementById('pos-print-frame')?.remove();
    const frame = document.createElement('iframe');
    frame.id = 'pos-print-frame';
    frame.title = 'In hóa đơn';
    frame.setAttribute('aria-hidden', 'true');
    frame.tabIndex = -1;
    Object.assign(frame.style, { position: 'fixed', right: '0', bottom: '0', width: '0', height: '0', border: '0', visibility: 'hidden' });
    frame.src = route('sales.print', { sale: id, auto: 1 });
    document.body.appendChild(frame);
}
const printInWindow = (id) => window.open(route('sales.print', { sale: id, auto: 1 }), '_blank', 'noopener');

/* ---------- Lập hóa đơn ---------- */
const idemKey = ref(newKey());
const submitting = ref(false);
const submitErrors = ref({});
const canPay = computed(() => !!cart.value.length && !!quote.value && !stale.value && !hasErrors.value && !!soldBy.value);
const payBlocked = computed(() => !canPay.value || !!debtMessage.value || changeBlocked.value || needCustomer.value);

function submit() {
    if (submitting.value || payBlocked.value) return;
    submitting.value = true;
    submitErrors.value = {};
    router.post(
        route('pos.store'),
        {
            ...cartPayload(),
            payments: payRows.value.filter((r) => rowAmount(r) > 0).map((r) => ({ method: r.method, amount: rowAmount(r) })),
            note: note.value || null,
            idempotency_key: idemKey.value,
            expected_total: total.value,
            sold_at: soldAt.value ? localIso(soldAt.value) : null,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                resetCart();
                idemKey.value = newKey();
                runSearch(); // cập nhật số tồn, hàng vừa bán
                if (isNarrow.value) view.value = startView();
            },
            onError: (errs) => {
                submitErrors.value = errs;
            },
            onFinish: () => (submitting.value = false),
        },
    );
}
const submitError = computed(() => {
    const e = submitErrors.value;
    const key = Object.keys(e)[0];
    return key ? e[key] : '';
});

// Hóa đơn vừa lập: tự in (nếu tích), hiện tiền thừa
const done = ref(null);
const doneOpen = ref(false);
watch(
    () => props.lastSale,
    (s) => {
        if (!s) return;
        done.value = s;
        doneOpen.value = true;
        if (autoPrint.value && props.canViewSales) printInFrame(s.id);
    },
    { immediate: true },
);

/* ---------- Đơn chờ (lưu ở trình duyệt này) ---------- */
const HELD_KEY = 'pos.sales.held';
const held = ref(readStore(HELD_KEY, []));
const heldOpen = ref(false);
const saveHeld = () => writeStore(HELD_KEY, held.value);
function snapshot() {
    return {
        id: newKey(),
        at: new Date().toISOString(),
        label: customer.value?.name || cart.value.map((l) => l.name).join(', ').slice(0, 60),
        state: { cart: cart.value, customer: customer.value, applyTier: applyTier.value, inv: { ...invDiscount }, note: note.value },
    };
}
function holdCurrent() {
    if (!cart.value.length) return;
    held.value.unshift(snapshot());
    saveHeld();
    resetCart();
    toast.add({ severity: 'info', summary: 'Đã lưu đơn chờ.', life: 2000 });
}
function resumeHeld(h) {
    if (cart.value.length) held.value.unshift(snapshot());
    held.value = held.value.filter((x) => x.id !== h.id);
    saveHeld();
    const s = h.state;
    // Đơn chờ lưu trước khi tắt Combo & liệu trình: bỏ các dòng gói vì không bán được nữa
    const lines = s.cart.filter((l) => l.type !== 'package' || on('packages'));
    if (lines.length < s.cart.length) {
        toast.add({ severity: 'warn', summary: `Đã bỏ ${s.cart.length - lines.length} gói khỏi đơn vì cửa hàng đang tắt Combo & liệu trình.`, life: 4000 });
    }
    // Đơn chờ lưu từ bản cũ có thể thiếu vài trường
    cart.value = lines.map((l) => ({ prices: [], tiers: [], default_price_list_id: null, kind: l.type, image_url: null, ...l, staff_id: undefined }));
    customer.value = s.customer;
    applyTier.value = s.applyTier;
    invDiscount.type = s.inv.type;
    invDiscount.value = s.inv.value;
    invDiscountOpen.value = !!s.inv.value;
    note.value = s.note ?? '';
    noteOpen.value = !!note.value;
    heldOpen.value = false;
}
function dropHeld(h) {
    held.value = held.value.filter((x) => x.id !== h.id);
    saveHeld();
}
const fmtTime = (iso) => new Date(iso).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
const fmtDate = (iso) => new Date(iso).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

/* ---------- Điện thoại, máy tính bảng dọc: hai tab ---------- */
const NARROW = '(max-width: 1023px)';
// Máy tính: 2 cột cao vừa khít màn hình (đo vị trí thật, không đoán chiều cao thanh tiêu đề)
const posEl = ref(null);
function fitHeight() {
    const el = posEl.value;
    if (!el) return;
    if (isNarrow.value) {
        el.style.height = '';
        return;
    }
    const top = el.getBoundingClientRect().top + window.scrollY;
    el.style.height = `${Math.max(480, window.innerHeight - top - 16)}px`;
}
const isNarrow = ref(window.matchMedia(NARROW).matches);
const startView = () => (layout.value === 'scan' ? 'order' : 'items'); // mẫu Quét mã mở sẵn đơn hàng (có ô quét)
const view = ref(startView()); // items | order
const scanDesk = computed(() => layout.value === 'scan' && !isNarrow.value);
// Mẫu Quét mã: gõ tên ở ô trên đơn hàng thì tìm mọi loại, không theo danh mục đang chọn
const searchType = computed(() => (layout.value === 'scan' && !pickOpen.value && (scanDesk.value || view.value === 'order') ? 'all' : tab.value));
watch(view, () => layout.value === 'scan' && tab.value !== 'all' && runSearch());
watch(layout, () => {
    view.value = startView();
    pickOpen.value = false;
    query.value = '';
    runSearch();
    nextTick(fitHeight);
});
let mql = null;
const onMql = () => {
    isNarrow.value = !!mql?.matches;
    nextTick(fitHeight);
};

const itemMode = computed(() => (layout.value === 'list' || layout.value === 'scan' ? 'list' : 'cards'));
const searchHint = computed(() => (isNarrow.value ? 'Tìm tên, mã hàng' : 'Tìm tên, mã, mã vạch (F2)'));

/* ---------- Phím tắt ---------- */
function onKey(e) {
    if (e.key === 'F2') {
        e.preventDefault();
        focusSearch();
    } else if (e.key === 'F9') {
        e.preventDefault();
        submit();
    }
}
onMounted(() => {
    resetPayment();
    window.addEventListener('keydown', onKey);
    window.addEventListener('keydown', onScanKey, true);
    mql = window.matchMedia(NARROW);
    onMql();
    mql.addEventListener?.('change', onMql);
    clock = setInterval(() => (nowTick.value = new Date()), 30000);
    window.addEventListener('resize', fitHeight);
    runSearch();
    if (!isNarrow.value) nextTick(focusSearch);
});
onBeforeUnmount(() => {
    clearTimeout(quoteTimer);
    clearTimeout(searchTimer);
    clearInterval(clock);
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('keydown', onScanKey, true);
    window.removeEventListener('resize', fitHeight);
    mql?.removeEventListener?.('change', onMql);
    document.getElementById('pos-print-frame')?.remove();
});

const qtyStep = (line) => (line.allow_decimal ? 0.5 : 1);
const stockLow = (line) => line.track_stock && line.on_hand !== null && (line.qty || 0) > line.on_hand;
const lineDiscountText = (line) =>
    line.discount_value > 0 ? (line.discount_type === 'percent' ? `-${line.discount_value}%` : `-${money(line.discount_value)}`) : '';
</script>

<template>
    <Head title="Bán hàng" />

    <AppLayout title="Bán hàng">
        <!-- Điện thoại / máy tính bảng dọc: chuyển giữa chọn hàng và đơn hàng -->
        <div v-if="isNarrow" class="pos-switch" role="tablist" aria-label="Trang bán hàng">
            <button type="button" role="tab" :aria-selected="view === 'items'" :class="{ on: view === 'items' }" @click="view = 'items'">
                <i class="pi pi-th-large" aria-hidden="true" /> Chọn hàng
            </button>
            <button type="button" role="tab" :aria-selected="view === 'order'" :class="{ on: view === 'order' }" @click="view = 'order'">
                <i class="pi pi-shopping-cart" aria-hidden="true" /> Đơn hàng
                <span v-if="cart.length" class="pos-count">{{ cart.length }}</span>
            </button>
        </div>

        <div ref="posEl" class="pos" :data-layout="layout" :class="{ 'pos-narrow': isNarrow }">
            <!-- Chọn hàng (mẫu Quét mã trên máy tính: nằm trong hộp thoại, xem bên dưới) -->
            <section v-if="!scanDesk" v-show="!isNarrow || view === 'items'" class="app-panel pos-find" aria-label="Chọn hàng">
                <div class="pos-find-in">
                    <div class="pos-find-top">
                        <InputText
                            ref="searchEl"
                            v-model="query"
                            class="pos-search"
                            data-nocap
                            type="search"
                            :placeholder="searchHint"
                            aria-label="Tìm hàng hoặc quét mã vạch"
                            autocomplete="off"
                            fluid
                            @keydown.enter.prevent="onSearchEnter"
                        />
                        <Button icon="pi pi-table" severity="secondary" outlined aria-label="Mẫu giao diện" title="Mẫu giao diện" class="pos-iconbtn" @click="layoutOpen = true" />
                    </div>
                    <div class="pos-tabs" role="tablist" aria-label="Loại mặt hàng">
                        <button v-for="t in TABS" :key="t.value" type="button" role="tab" :aria-selected="tab === t.value" :class="{ on: tab === t.value }" @click="tab = t.value">
                            <i :class="['pi', KINDS[t.value]?.icon ?? 'pi-th-large']" aria-hidden="true" /> {{ t.label }}
                        </button>
                    </div>
                    <div class="pos-results">
                        <p v-if="allHint && results.length" class="pos-hint">{{ allHint }}</p>
                        <p v-if="!results.length && !loading" class="pos-empty">{{ emptyText }}</p>
                        <PosItems v-else :items="results" :mode="itemMode" :inCart="inCart" :defaultImages="defaultImages" @add="addItem" />
                        <p v-if="moreHint" class="pos-more">Còn mặt hàng khác, gõ tên để tìm.</p>
                    </div>
                </div>
            </section>

            <!-- Khách, đơn hàng và thanh toán -->
            <section v-show="!isNarrow || view === 'order'" class="app-panel pos-cart" aria-label="Đơn hàng và thanh toán">
                <div class="pos-cart-body">
                    <!-- Khách hàng, nhân viên bán -->
                    <div class="pos-top">
                        <div class="pos-field pos-field-cust">
                            <span class="pos-field-label">
                                Khách hàng
                                <HelpTip v-if="!customer">Gõ tên, SĐT, 4 số cuối SĐT hoặc mã khách. Bỏ trống nếu là khách lẻ.</HelpTip>
                            </span>
                            <AutoComplete
                                v-if="!customer"
                                v-model="custQuery"
                                :suggestions="custSuggestions"
                                optionLabel="name"
                                placeholder="Tên hoặc SĐT"
                                aria-label="Chọn khách hàng, bỏ trống nếu là khách lẻ"
                                data-nocap
                                fluid
                                @complete="searchCustomers"
                                @item-select="pickCustomer"
                            >
                                <template #option="{ option }">
                                    <div class="pos-opt">
                                        <span>{{ option.name }} <small>{{ formatPhone(option.phone) }}</small></span>
                                        <TierBadge :tier="option.tier" show-discount />
                                    </div>
                                </template>
                            </AutoComplete>
                            <div v-else class="pos-cust">
                                <div class="pos-cust-main">
                                    <strong>{{ customer.name }}</strong>
                                    <small>{{ formatPhone(customer.phone) }}</small>
                                    <TierBadge :tier="customer.tier" show-discount />
                                    <span v-if="customer.debt_balance > 0" class="pos-debt">Đang nợ {{ money(customer.debt_balance) }}</span>
                                    <span v-if="profile?.packages?.length" class="pos-pkg">Còn {{ profile.packages.length }} gói<template v-if="pkgExpiringSoon"> ({{ pkgExpiringSoon }} sắp hết hạn)</template></span>
                                </div>
                                <div class="pos-cust-actions">
                                    <button type="button" class="pos-link" :disabled="!profile" @click="infoOpen = true"><i class="pi pi-id-card" aria-hidden="true" /> Thông tin</button>
                                    <button type="button" class="pos-link" :disabled="!profile" @click="historyOpen = true"><i class="pi pi-history" aria-hidden="true" /> Lịch sử mua{{ profile ? ` (${profile.orders_count})` : '' }}</button>
                                </div>
                                <Button icon="pi pi-times" text rounded severity="secondary" class="pos-cust-x" aria-label="Bỏ chọn khách" @click="customer = null" />
                            </div>
                        </div>
                        <label v-if="on('commission')" class="pos-field pos-field-staff">
                            <span class="pos-field-label">Nhân viên bán <span class="app-req" aria-hidden="true">*</span></span>
                            <Select v-model="soldBy" :options="staffOptions" optionLabel="label" optionValue="value" filter aria-label="Nhân viên bán" fluid />
                        </label>
                    </div>

                    <!-- Đơn hàng -->
                    <div class="pos-order">
                        <!-- Mẫu Quét mã: ô quét nằm trên đơn hàng, gõ tên thì kết quả hiện ngay bên dưới -->
                        <div v-if="layout === 'scan'" class="pos-scan">
                            <InputText
                                ref="scanEl"
                                v-model="query"
                                class="pos-search"
                                data-nocap
                                type="search"
                                :placeholder="isNarrow ? 'Mã hàng hoặc tên hàng' : 'Quét mã vạch hoặc gõ tên hàng (F2)'"
                                aria-label="Quét mã vạch hoặc tìm hàng"
                                autocomplete="off"
                                fluid
                                @keydown.enter.prevent="onSearchEnter"
                                @keydown.esc="query = ''"
                            />
                            <template v-if="!isNarrow">
                                <Button icon="pi pi-th-large" label="Chọn hàng" severity="secondary" outlined class="pos-iconbtn" @click="openPicker" />
                                <Button icon="pi pi-table" severity="secondary" outlined aria-label="Mẫu giao diện" title="Mẫu giao diện" class="pos-iconbtn" @click="layoutOpen = true" />
                            </template>
                            <div v-if="dropOpen" class="pos-drop">
                                <PosItems v-if="results.length" :items="results" mode="list" :inCart="inCart" :defaultImages="defaultImages" @add="addFromDrop" />
                                <p v-else class="pos-empty">{{ emptyText }}</p>
                            </div>
                        </div>

                        <div class="pos-lines-head">
                            <strong>Đơn hàng</strong>
                            <span v-if="cart.length" class="pos-chip">{{ cart.length }} dòng</span>
                            <span class="pos-held-btns">
                                <button type="button" class="pos-opt-btn" :disabled="!cart.length" @click="holdCurrent"><i class="pi pi-pause" aria-hidden="true" /> Lưu chờ</button>
                                <button type="button" class="pos-opt-btn" :class="{ on: held.length }" :disabled="!held.length" @click="heldOpen = true">
                                    <i class="pi pi-list" aria-hidden="true" /> Đơn chờ{{ held.length ? ` (${held.length})` : '' }}
                                </button>
                                <Button icon="pi pi-trash" text rounded severity="danger" aria-label="Xóa hết đơn hàng" title="Xóa hết" :disabled="!cart.length" @click="resetCart" />
                            </span>
                        </div>
                        <p v-if="!cart.length" class="pos-empty pos-empty-cart">Chưa có mặt hàng. Quét mã vạch hoặc chọn hàng để bắt đầu.</p>
                        <ul v-else class="pos-lines">
                            <li v-for="{ line, i } in orderView" :key="line.key" class="pos-line">
                                <div class="pos-line-top">
                                    <span class="pos-line-no" aria-hidden="true">{{ i + 1 }}</span>
                                    <span class="pos-line-img" :data-kind="line.kind">
                                        <img v-if="imageOf(line)" :src="imageOf(line)" alt="" />
                                        <i v-else :class="['pi', KINDS[line.kind]?.icon || 'pi-box']" aria-hidden="true" />
                                    </span>
                                    <div class="pos-line-name">
                                        <strong>{{ line.name }}</strong>
                                        <small>
                                            {{ KINDS[line.kind]?.label }} · {{ money(lineView(i).unitPrice) }}<template v-if="line.unit">/{{ line.unit }}</template><template v-if="line.validity_label"> · hạn {{ line.validity_label }}</template>
                                            <span v-if="lineDiscountText(line)" class="pos-tag pos-tag-off">{{ lineDiscountText(line) }}</span>
                                        </small>
                                    </div>
                                    <strong class="pos-line-total" :class="{ 'pos-dim': stale }">{{ money(lineView(i).total) }}</strong>
                                </div>

                                <div class="pos-line-mid">
                                    <InputNumber
                                        v-if="line.type !== 'package'"
                                        v-model="line.qty"
                                        class="pos-qty"
                                        showButtons
                                        buttonLayout="horizontal"
                                        :step="qtyStep(line)"
                                        :min="line.allow_decimal ? 0.001 : 1"
                                        :minFractionDigits="0"
                                        :maxFractionDigits="line.allow_decimal ? 3 : 0"
                                        locale="vi-VN"
                                        :aria-label="`Số lượng ${line.name}`"
                                        :input-props="{ inputmode: 'decimal' }"
                                    />
                                    <span v-else class="pos-muted pos-line-pkg">1 gói</span>
                                    <Select
                                        v-if="priceOptions(line).length > 1"
                                        v-model="line.price_list_id"
                                        :options="priceOptions(line)"
                                        optionLabel="label"
                                        optionValue="value"
                                        class="pos-price-sel"
                                        size="small"
                                        :aria-label="`Bảng giá ${line.name}`"
                                    />
                                    <span class="pos-line-tools">
                                        <Button
                                            v-if="canDiscount"
                                            icon="pi pi-percentage"
                                            text
                                            rounded
                                            severity="secondary"
                                            :aria-label="`Giảm giá ${line.name}`"
                                            :aria-expanded="line.open"
                                            @click="line.open = !line.open"
                                        />
                                        <Button icon="pi pi-trash" text rounded severity="danger" :aria-label="`Xóa ${line.name}`" @click="removeLine(i)" />
                                    </span>
                                </div>

                                <div v-if="line.open && canDiscount" class="pos-disc">
                                    <span>Giảm giá dòng</span>
                                    <SelectButton v-model="line.discount_type" :options="DISCOUNT_TYPES" optionLabel="label" optionValue="value" :allowEmpty="false" aria-label="Kiểu giảm giá" />
                                    <InputNumber
                                        v-model="line.discount_value"
                                        :min="0"
                                        :max="line.discount_type === 'percent' ? 100 : undefined"
                                        :maxFractionDigits="line.discount_type === 'percent' ? 2 : decimals"
                                        locale="vi-VN"
                                        placeholder="0"
                                        :aria-label="`Giảm giá ${line.name}`"
                                        :input-props="{ inputmode: 'decimal' }"
                                    />
                                </div>
                                <div v-if="tierFor(line)" class="pos-tier">
                                    <span>Từ {{ tierFor(line).min_qty }} được giá {{ money(tierFor(line).price) }}</span>
                                    <Button label="Áp dụng" size="small" text @click="line.price_list_id = tierFor(line).price_list_id" />
                                </div>
                                <p v-if="stockLow(line)" class="pos-warn">Chỉ còn {{ line.on_hand }} trong kho.</p>
                                <!-- Server tính tiền cũng báo đúng câu này (lines.i.id): chỉ hiện một dòng -->
                                <p v-if="line.type === 'package' && !customer && !lineError(i)" class="pos-warn">Bán combo / liệu trình cần chọn khách hàng.</p>
                                <p v-if="lineError(i)" class="pos-error" role="alert">{{ lineError(i) }}</p>
                            </li>
                        </ul>
                    </div>

                    <!-- Thanh toán -->
                    <div class="pos-checkout">
                        <div class="pos-extra">
                            <button type="button" class="pos-opt-btn" :class="{ on: note }" :aria-expanded="noteOpen" @click="noteOpen = !noteOpen">
                                <i class="pi pi-pencil" aria-hidden="true" /> Ghi chú
                            </button>
                            <button v-if="canViewSales" type="button" class="pos-opt-btn" :class="{ on: autoPrint }" :aria-pressed="autoPrint" @click="autoPrint = !autoPrint">
                                <i :class="['pi', autoPrint ? 'pi-check-square' : 'pi-stop']" aria-hidden="true" /> In hóa đơn
                            </button>
                            <button
                                type="button"
                                class="pos-opt-btn"
                                :class="{ warn: soldAt }"
                                :disabled="!canBackdate"
                                :title="canBackdate ? 'Đổi ngày giờ hóa đơn' : 'Bạn không có quyền đổi ngày giờ hóa đơn'"
                                @click="openDate"
                            >
                                <i class="pi pi-calendar" aria-hidden="true" /> {{ soldAtText }}
                            </button>
                            <button v-if="soldAt" type="button" class="pos-link" @click="soldAt = null">Về hiện tại</button>
                            <Textarea v-if="noteOpen" v-model="note" rows="2" maxlength="500" autoResize fluid placeholder="Ghi chú trên hóa đơn" aria-label="Ghi chú hóa đơn" />
                        </div>

                        <p v-if="generalError" class="pos-error" role="alert">{{ generalError }}</p>

                        <dl class="pos-sum" :class="{ 'pos-dim': stale }">
                            <div>
                                <dt>Tạm tính ({{ fmtQty(itemCount) }} món)</dt>
                                <dd>{{ money(shownSubtotal) }}</dd>
                            </div>
                            <div v-if="tierDiscount > 0">
                                <dt>
                                    <label class="pos-check">
                                        <Checkbox v-model="applyTier" binary input-id="pos-tier" />
                                        <span>Giảm hạng {{ customer.tier?.name }} ({{ tierDiscount }}%)</span>
                                    </label>
                                </dt>
                                <dd>{{ totals?.tier_discount > 0 ? `-${money(totals.tier_discount)}` : '0' }}</dd>
                            </div>
                            <div v-if="canDiscount">
                                <dt>
                                    <button type="button" class="pos-link" :aria-expanded="invDiscountOpen" @click="invDiscountOpen = !invDiscountOpen">
                                        Giảm giá hóa đơn <i class="pi pi-pencil" aria-hidden="true" />
                                    </button>
                                </dt>
                                <dd>{{ totals?.discount_amount > 0 ? `-${money(totals.discount_amount)}` : '0' }}</dd>
                            </div>
                            <div v-if="invDiscountOpen && canDiscount" class="pos-disc">
                                <SelectButton v-model="invDiscount.type" :options="DISCOUNT_TYPES" optionLabel="label" optionValue="value" :allowEmpty="false" aria-label="Kiểu giảm giá hóa đơn" />
                                <InputNumber
                                    v-model="invDiscount.value"
                                    :min="0"
                                    :max="invDiscount.type === 'percent' ? 100 : undefined"
                                    :maxFractionDigits="invDiscount.type === 'percent' ? 2 : decimals"
                                    locale="vi-VN"
                                    placeholder="0"
                                    aria-label="Giảm giá cả hóa đơn"
                                    :input-props="{ inputmode: 'decimal' }"
                                />
                            </div>
                            <div v-if="totals?.tax_total > 0">
                                <dt>Thuế</dt>
                                <dd>{{ money(totals.tax_total) }}</dd>
                            </div>
                            <div v-if="totals && totals.rounding_amount !== 0">
                                <dt>Làm tròn</dt>
                                <dd>{{ totals.rounding_amount > 0 ? '+' : '' }}{{ money(totals.rounding_amount) }}</dd>
                            </div>
                            <div class="pos-sum-total">
                                <dt>Khách cần trả</dt>
                                <dd>{{ money(shownTotal) }}</dd>
                            </div>
                        </dl>

                        <div class="pos-pay-block">
                            <div v-for="(row, i) in payRows" :key="row.key" class="pos-pay-row">
                                <SelectButton v-model="row.method" :options="methodOptions" optionLabel="label" optionValue="value" :allowEmpty="false" :aria-label="`Hình thức trả ${i + 1}`" class="pos-methods" />
                                <div class="pos-amount">
                                    <InputNumber
                                        :modelValue="row.amount"
                                        :min="0"
                                        :maxFractionDigits="decimals"
                                        locale="vi-VN"
                                        :aria-label="`Số tiền khách trả ${i + 1}`"
                                        :input-props="{ inputmode: 'numeric' }"
                                        fluid
                                        @update:modelValue="(v) => onAmountModel(row, v)"
                                        @input="(e) => onAmountInput(row, e)"
                                        @blur="onAmountBlur(row)"
                                        @focus="selectAll"
                                    />
                                    <Button v-if="payRows.length > 1" icon="pi pi-times" text rounded severity="secondary" aria-label="Bỏ dòng thanh toán" @click="removePayRow(i)" />
                                </div>
                                <div class="pos-quick">
                                    <Button v-if="i === 0" label="Đủ tiền" size="small" severity="secondary" outlined @mousedown.prevent @click="setAmount(row, Math.max(0, total - (paidSum - rowAmount(row))))" />
                                    <Button v-for="v in suggestions(row)" :key="v" :label="money(v)" size="small" severity="secondary" outlined @mousedown.prevent @click="setAmount(row, v)" />
                                    <button v-if="i === payRows.length - 1 && payRows.length < methodOptions.length" type="button" class="pos-link" title="Trả bằng nhiều hình thức" @click="addPayRow">
                                        <i class="pi pi-plus" aria-hidden="true" /> Hình thức khác
                                    </button>
                                </div>
                            </div>

                            <dl v-if="change > 0 || (owed > 0 && cart.length)" class="pos-sum">
                                <div v-if="change > 0" class="pos-sum-change">
                                    <dt>Tiền thừa trả khách</dt>
                                    <dd>{{ money(change) }}</dd>
                                </div>
                                <div v-if="owed > 0 && cart.length" class="pos-sum-owed">
                                    <dt>Còn thiếu (ghi công nợ)</dt>
                                    <dd>{{ money(owed) }}</dd>
                                </div>
                            </dl>
                            <p v-if="changeBlocked" class="pos-error" role="alert">Tiền thừa chỉ trả lại được từ tiền mặt.</p>
                            <p v-if="debtMessage" class="pos-error" role="alert">{{ debtMessage }}</p>
                        </div>
                        <p v-if="submitError" class="pos-error" role="alert">{{ submitError }}</p>
                    </div>

                    <div class="pos-payline">
                        <Button class="pos-pay" :loading="submitting" :disabled="payBlocked" @click="submit">
                            <span class="pos-pay-label">Thanh toán <small>(F9)</small></span>
                            <strong :class="{ 'pos-dim': stale }">{{ money(shownTotal) }}</strong>
                        </Button>
                    </div>
                </div>
            </section>
        </div>

        <!-- Thanh dưới cùng ở điện thoại khi đang chọn hàng -->
        <div v-if="isNarrow && view === 'items' && cart.length" class="pos-bar">
            <span>{{ cart.length }} dòng · <strong :class="{ 'pos-dim': stale }">{{ money(shownTotal) }}</strong></span>
            <Button label="Xem đơn, thanh toán" icon="pi pi-arrow-right" iconPos="right" @click="view = 'order'" />
        </div>

        <!-- Mẫu Quét mã: danh sách hàng để chọn khi không quét -->
        <AppDialog v-model:visible="pickOpen" modal header="Chọn hàng" :style="{ width: '60rem', maxWidth: '96vw' }">
            <div class="pos-pick">
                <InputText v-model="query" data-nocap type="search" placeholder="Tìm tên, mã hàng" aria-label="Tìm hàng" autocomplete="off" fluid @keydown.enter.prevent="onSearchEnter" />
                <div class="pos-tabs" role="tablist" aria-label="Loại mặt hàng">
                    <button v-for="t in TABS" :key="t.value" type="button" role="tab" :aria-selected="tab === t.value" :class="{ on: tab === t.value }" @click="tab = t.value">
                        <i :class="['pi', KINDS[t.value]?.icon ?? 'pi-th-large']" aria-hidden="true" /> {{ t.label }}
                    </button>
                </div>
                <div class="pos-results">
                    <p v-if="!results.length && !loading" class="pos-empty">{{ emptyText }}</p>
                    <PosItems v-else :items="results" mode="cards" :inCart="inCart" :defaultImages="defaultImages" @add="addItem" />
                    <p v-if="moreHint" class="pos-more">Còn mặt hàng khác, gõ tên để tìm.</p>
                </div>
            </div>
            <template #footer>
                <Button icon="pi pi-check" :label="cart.length ? `Xong (${cart.length} dòng)` : 'Xong'" @click="pickOpen = false" />
            </template>
        </AppDialog>

        <!-- Mẫu giao diện của riêng máy này -->
        <AppDialog v-model:visible="layoutOpen" modal header="Mẫu giao diện trên máy này" :style="{ width: '54rem', maxWidth: '96vw' }">
            <LayoutPicker :modelValue="layout" @update:modelValue="chooseLayout" />
            <p class="pos-muted pos-own">
                <template v-if="hasOwnLayout">Máy này đang dùng mẫu riêng.</template>
                <template v-else>Đang theo mẫu chung của cửa hàng.</template>
                <button v-if="hasOwnLayout" type="button" class="pos-link" @click="chooseLayout(null)">Dùng theo mẫu chung</button>
                <Link v-if="canSettings" :href="route('sales-settings.edit')" class="pos-link">Đổi mẫu chung ở Cài đặt bán hàng</Link>
            </p>
            <template #footer>
                <Button icon="pi pi-check" label="Xong" @click="layoutOpen = false" />
            </template>
        </AppDialog>

        <!-- Đổi ngày giờ hóa đơn -->
        <AppDialog v-model:visible="dateOpen" modal header="Ngày giờ hóa đơn" :style="{ width: '24rem', maxWidth: '96vw' }">
            <div class="pos-date">
                <DatePicker v-model="datePick" inline showTime hourFormat="24" :maxDate="new Date()" dateFormat="dd/mm/yy" />
            </div>
            <template #footer>
                <Button label="Hủy" severity="secondary" text @click="dateOpen = false" />
                <Button icon="pi pi-check" label="Dùng ngày giờ này" @click="applyDate" />
            </template>
        </AppDialog>

        <!-- Thông tin khách -->
        <AppDialog v-model:visible="infoOpen" modal :header="customer?.name || 'Khách hàng'" :style="{ width: '28rem', maxWidth: '96vw' }">
            <p v-if="!profile" class="pos-empty">Đang tải...</p>
            <template v-else>
                <dl class="pos-facts">
                    <div><dt>Mã khách</dt><dd>{{ profile.customer.code }}</dd></div>
                    <div><dt>Số điện thoại</dt><dd><a :href="`tel:${profile.customer.phone}`">{{ formatPhone(profile.customer.phone) }}</a></dd></div>
                    <div v-if="profile.customer.gender"><dt>Giới tính</dt><dd>{{ GENDER[profile.customer.gender] || profile.customer.gender }}</dd></div>
                    <div v-if="profile.customer.birth_date || profile.customer.birth_year"><dt>Ngày sinh</dt><dd>{{ profile.customer.birth_date || profile.customer.birth_year }}</dd></div>
                    <div v-if="profile.customer.address"><dt>Địa chỉ</dt><dd>{{ profile.customer.address }}</dd></div>
                    <div v-if="profile.customer.occupation"><dt>Nghề nghiệp</dt><dd>{{ profile.customer.occupation }}</dd></div>
                    <div><dt>Hạng</dt><dd><TierBadge :tier="profile.customer.tier" show-discount /></dd></div>
                    <div v-if="profile.customer.tier?.next">
                        <dt>Lên hạng {{ profile.customer.tier.next.name }}</dt>
                        <dd>còn {{ money(profile.customer.tier.next.remaining) }}</dd>
                    </div>
                    <div><dt>Tổng chi tiêu</dt><dd>{{ money(profile.customer.total_spent) }}</dd></div>
                    <div><dt>Số hóa đơn</dt><dd>{{ profile.orders_count }}</dd></div>
                    <div v-if="profile.customer.debt_balance > 0"><dt>Công nợ</dt><dd class="pos-debt">{{ money(profile.customer.debt_balance) }}</dd></div>
                    <div v-if="profile.customer.note" class="pos-facts-wide"><dt>Ghi chú</dt><dd>{{ profile.customer.note }}</dd></div>
                </dl>
                <div v-if="profile.packages.length" class="pos-pkgs">
                    <strong>Gói đang có</strong>
                    <ul>
                        <li v-for="p in profile.packages" :key="p.id">{{ p.name }} <small>{{ pkgNote(p) }}</small></li>
                    </ul>
                    <a :href="route('customer_packages.index', { customer: customer.id })" target="_blank" rel="noopener">Xem / dùng buổi</a>
                </div>
            </template>
        </AppDialog>

        <!-- Lịch sử mua -->
        <AppDialog v-model:visible="historyOpen" modal :header="`Lịch sử mua · ${customer?.name ?? ''}`" :style="{ width: '34rem', maxWidth: '96vw' }">
            <p v-if="!profile" class="pos-empty">Đang tải...</p>
            <p v-else-if="!profile.sales.length" class="pos-empty">Khách chưa có hóa đơn nào.</p>
            <ul v-else class="pos-hist">
                <li v-for="s in profile.sales" :key="s.id">
                    <div class="pos-hist-top">
                        <a v-if="canViewSales" :href="route('sales.show', s.id)" target="_blank" rel="noopener" class="pos-hist-code">{{ s.code }}</a>
                        <span v-else class="pos-hist-code">{{ s.code }}</span>
                        <small>{{ fmtDate(s.sold_at) }}</small>
                        <strong>{{ money(s.total) }}</strong>
                    </div>
                    <p class="pos-hist-items">{{ s.items }}</p>
                    <div class="pos-hist-tags">
                        <span v-if="s.debt_amount > 0" class="pos-tag pos-tag-off">Nợ {{ money(s.debt_amount) }}</span>
                        <span v-if="STATUS_LABEL[s.status]" class="pos-tag">{{ STATUS_LABEL[s.status] }}</span>
                    </div>
                </li>
            </ul>
            <p v-if="profile && profile.orders_count > profile.sales.length" class="pos-muted">Hiện {{ profile.sales.length }} hóa đơn gần nhất / {{ profile.orders_count }}.</p>
        </AppDialog>

        <!-- Đơn chờ -->
        <AppDialog v-model:visible="heldOpen" modal header="Đơn chờ" :style="{ width: '28rem', maxWidth: '96vw' }">
            <ul class="pos-held">
                <li v-for="h in held" :key="h.id">
                    <div>
                        <strong>{{ h.label || 'Đơn chờ' }}</strong>
                        <small>{{ h.state.cart.length }} dòng · lưu lúc {{ fmtTime(h.at) }}</small>
                    </div>
                    <Button label="Mở" size="small" @click="resumeHeld(h)" />
                    <Button icon="pi pi-trash" text rounded severity="danger" aria-label="Xóa đơn chờ" @click="dropHeld(h)" />
                </li>
            </ul>
        </AppDialog>

        <!-- Đã lập hóa đơn -->
        <AppDialog v-model:visible="doneOpen" modal :header="`Đã lập hóa đơn ${done?.code ?? ''}`" :style="{ width: '26rem', maxWidth: '96vw' }">
            <dl v-if="done" class="pos-sum">
                <div>
                    <dt>Tổng tiền</dt>
                    <dd>{{ money(done.total) }}</dd>
                </div>
                <div v-if="done.change_amount > 0" class="pos-sum-total">
                    <dt>Tiền thừa trả khách</dt>
                    <dd>{{ money(done.change_amount) }}</dd>
                </div>
                <div v-if="done.debt_amount > 0" class="pos-sum-owed">
                    <dt>Ghi nợ</dt>
                    <dd>{{ money(done.debt_amount) }}</dd>
                </div>
            </dl>
            <p v-if="autoPrint && canViewSales" class="pos-muted">Đang gửi lệnh in hóa đơn...</p>
            <template #footer>
                <Button v-if="done?.can_view" label="Xem hóa đơn" severity="secondary" text @click="router.visit(route('sales.show', done.id))" />
                <Button v-if="canViewSales" icon="pi pi-print" :label="autoPrint ? 'In lại' : 'In hóa đơn'" severity="secondary" outlined @click="printInWindow(done.id)" />
                <Button icon="pi pi-plus" label="Đơn mới" autofocus @click="doneOpen = false" />
            </template>
        </AppDialog>
    </AppLayout>
</template>
