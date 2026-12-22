<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import DateAfterPicker from '@/Components/DateAfterPicker.vue';
import DurationInput from '@/Components/DurationInput.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useMoney } from '@/composables/useMoney';
import { usePermission } from '@/composables/usePermission';
import { addDays, daysBetween, formatYmd, longDate, toYmd } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import { addValidity, daysAfter, daysLeftLabel, durationLabel, unitLabel } from '@/utils/validity';
import './packages.css';

/**
 * Gói của khách: tìm khách -> thấy mọi combo / liệu trình khách đang có -> bấm "Dùng" -> xác nhận là trừ buổi.
 * Khách đã trả tiền từ lúc mua gói nên không có giỏ hàng hay thanh toán ở đây.
 * Cũng bán gói được ngay tại trang này (có giảm giá, ghi nợ) và thu nợ khách.
 */
const props = defineProps({
    customer: { type: Object, default: null }, // { id, code, name, phone, avatar_url, debt_balance }
    packages: { type: Array, default: () => [] },
    debtEntries: { type: Array, default: () => [] },
    staff: { type: Array, default: () => [] }, // [{ id, name }]
    paymentMethods: { type: Array, default: () => [] }, // [{ value, label }]
    templates: { type: Array, default: () => [] }, // mẫu gói để bán (rỗng nếu không có quyền bán)
    undoWindow: { type: Number, default: 10 },
    defaultStaffId: { type: Number, default: null },
    attention: { type: Array, default: () => [] }, // gói sắp hết hạn / sắp hết buổi (khi chưa chọn khách)
    today: { type: String, default: null }, // 'YYYY-MM-DD' theo server
});

const { can } = usePermission();
const { money, round, config } = useMoney();
const decimals = computed(() => Number(config.value.decimals) || 0);

const newKey = () => (globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);
const roundTo = (n) => Number(Number(n).toFixed(decimals.value));

const fmtDate = (iso) => (iso ? new Date(iso).toLocaleDateString('vi-VN') : '');
const fmtTime = (iso) =>
    iso ? new Date(iso).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';

async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}

/* ---------- Tìm khách ---------- */
const query = ref(props.customer ? { ...props.customer } : '');
const suggestions = ref([]);
let searchSeq = 0;

async function searchCustomers(e) {
    const seq = ++searchSeq;
    const term = (e.query ?? '').trim();
    if (!term) {
        suggestions.value = [];
        return;
    }
    try {
        const rows = await getJson(route('customer_packages.customers', { q: term }));
        if (seq === searchSeq) suggestions.value = rows;
    } catch {
        if (seq === searchSeq) suggestions.value = [];
    }
}
/** { combo, course, ended } -> "Đang dùng 2 combo, 1 liệu trình · đã kết thúc 3 gói" / "Đã kết thúc 1 gói" / "Chưa có gói". */
function ownedText(c) {
    if (!c) return '';
    const now = [c.combo && `${c.combo} combo`, c.course && `${c.course} liệu trình`].filter(Boolean).join(', ');
    if (now) return `Đang dùng ${now}${c.ended ? ` · đã kết thúc ${c.ended} gói` : ''}`;
    return c.ended ? `Đã kết thúc ${c.ended} gói` : 'Chưa có gói';
}
const openCustomer = (id) => router.get(route('customer_packages.index'), { customer: id });
const attentionText = (a) =>
    [daysLeftLabel(a.days_left), ...a.low_items].filter(Boolean).join(' · ');
const pickCustomer = (e) => router.get(route('customer_packages.index'), { customer: e.value.id }, { preserveScroll: false });
function onQueryClear() {
    if (props.customer) router.get(route('customer_packages.index'));
}

/* ---------- Danh sách gói ---------- */
const tab = ref('current');
const tabOptions = computed(() => [
    { value: 'current', label: `Đang dùng (${current.value.length})` },
    { value: 'ended', label: `Đã kết thúc (${ended.value.length})` },
]);
const current = computed(() => props.packages.filter((p) => p.status === 'active' || p.status === 'warranty'));
const ended = computed(() => props.packages.filter((p) => ['closed', 'expired', 'cancelled'].includes(p.status)));
const shown = computed(() => (tab.value === 'current' ? current.value : ended.value));

const STATUS_SEVERITY = { active: 'success', warranty: 'info', closed: 'secondary', expired: 'danger', cancelled: 'danger' };
const progress = (i) => (i.total_qty ? Math.min(100, Math.round((i.used_qty / i.total_qty) * 100)) : 0);

function expiryText(p) {
    if (p.status === 'cancelled') return `Đã hủy ngày ${fmtDate(p.cancelled_at)}${p.refund_amount > 0 ? ` · hoàn ${money(p.refund_amount)}` : ''}`;
    if (!p.expires_on) return 'Không có hạn sử dụng';
    const until = formatYmd(p.expires_on);
    if (p.status === 'expired') return `Hết hạn ngày ${until}`;
    if (p.status !== 'active') return `Hạn dùng đến ${until}`;
    if (p.days_left === 0) return `Hết hạn hôm nay (${until})`;
    return `Hạn đến ${until} · ${daysLeftLabel(p.days_left)}`;
}
const expirySoon = (p) => p.status === 'active' && p.days_left !== null && p.days_left <= 7;

function warrantyText(p) {
    if (p.status === 'warranty') return `Bảo hành đến ${fmtDate(p.warranty_until)} (còn ${p.warranty_left_days} ngày)`;
    if (p.status === 'closed' && p.warranty_until) return `Hết bảo hành ngày ${fmtDate(p.warranty_until)}`;
    if (p.warranty_label) return `Bảo hành ${p.warranty_label} sau khi dùng hết`;
    return '';
}

/* ---------- Hoàn tác nhanh sau khi trừ buổi ---------- */
const lastUse = ref(null); // { id, label }
let lastUseTimer = null;
function clearLastUse() {
    clearTimeout(lastUseTimer);
    lastUse.value = null;
}
async function showLastUse(pkg) {
    try {
        const rows = await getJson(route('customer_packages.history', pkg.id));
        const row = rows.find((r) => r.type === 'use' && r.can_undo);
        if (!row) return;
        clearTimeout(lastUseTimer);
        lastUse.value = { id: row.id, label: `${row.quantity} buổi ${row.service_name ?? ''} (${pkg.name})` };
        lastUseTimer = setTimeout(() => (lastUse.value = null), props.undoWindow * 60 * 1000);
    } catch {
        // không lấy được thì thôi, vẫn hoàn tác được trong lịch sử
    }
}
function undoLast() {
    if (!lastUse.value) return;
    router.post(route('customer_packages.undo', lastUse.value.id), {}, { preserveScroll: true, onSuccess: clearLastUse });
}
onBeforeUnmount(() => clearTimeout(lastUseTimer));

/* ---------- Dùng buổi ---------- */
const STAFF_KEY = 'pos.packages.staff'; // nhớ nhân viên thực hiện lần trước
const useDlg = ref(false);
const useCtx = ref({ pkg: null, item: null, warranty: false });
const useForm_ = useForm({ item_id: null, staff_id: null, quantity: 1, note: '', idempotency_key: '' });
const staffOptions = computed(() => props.staff.map((s) => ({ value: s.id, label: s.name })));

function rememberedStaff() {
    try {
        const saved = Number(localStorage.getItem(STAFF_KEY));
        if (props.staff.some((s) => s.id === saved)) return saved;
    } catch {
        // bỏ qua
    }
    return props.defaultStaffId;
}
function openUse(pkg, item, warranty = false) {
    useCtx.value = { pkg, item, warranty };
    useForm_.clearErrors();
    useForm_.item_id = item.id;
    useForm_.staff_id = rememberedStaff();
    useForm_.quantity = 1;
    useForm_.note = '';
    useForm_.idempotency_key = newKey();
    useDlg.value = true;
}
const useRemainingAfter = computed(() => {
    const item = useCtx.value.item;
    if (!item || item.remaining === null) return null;
    return Math.max(0, item.remaining - (useForm_.quantity || 1));
});
function submitUse() {
    const { pkg, warranty } = useCtx.value;
    useForm_.post(route(warranty ? 'customer_packages.warranty' : 'customer_packages.use', pkg.id), {
        preserveScroll: true,
        onSuccess: () => {
            try {
                localStorage.setItem(STAFF_KEY, String(useForm_.staff_id));
            } catch {
                // bỏ qua
            }
            useDlg.value = false;
            if (!warranty) {
                showLastUse(pkg);
                const left = useCtx.value.item.remaining === null ? null : useCtx.value.item.remaining - (useForm_.quantity || 1);
                if (left === null || left > 0) openRemind(pkg, useCtx.value.item);
            }
        },
    });
}

/* ---------- Đặt lịch nhắc sau khi dùng gói (module Lịch hẹn) ---------- */
// Chỉ hiện khi có module Lịch hẹn và người dùng có quyền đặt lịch; gói còn buổi mới hỏi.
const canRemind = computed(() => can('appointments.manage') && route().has('appointments.store'));
const todayYmd = computed(() => props.today ?? toYmd(new Date()));
const remindDlg = ref(false);
const remindKey = ref(0);
const remindCtx = ref({ pkg: null, item: null });
const remind = useForm({ customer_id: null, date: null, time: '', source: 'package_use', items: [] });
const REMIND_MAX_DAYS = 730; // như Lịch hẹn (AppointmentService::MAX_DAYS_AHEAD)
// Lịch nhắc dùng gói phải hẹn trong hạn gói: không cho chọn quá ngày hết hạn
const remindMaxDays = computed(() => {
    const exp = remindCtx.value.pkg?.expires_on;
    return exp ? Math.max(0, Math.min(REMIND_MAX_DAYS, daysBetween(todayYmd.value, exp))) : REMIND_MAX_DAYS;
});
// Nhắc lại theo gói ({ qty, unit }: "1 tháng" / "7 ngày") đổi ra số ngày tính từ hôm nay
const remindFromPkg = computed(() => daysAfter(todayYmd.value, remindCtx.value.pkg?.remind));
const remindPresets = computed(() => {
    const d = remindFromPkg.value;
    const own = d ? [{ days: d, label: `${durationLabel(remindCtx.value.pkg.remind)} (theo gói)` }] : [];
    return [...own, ...[7, 14, 30].filter((n) => n !== d).map((n) => ({ days: n }))].filter((p) => p.days <= remindMaxDays.value);
});
const remindError = computed(() => remind.errors.date ?? remind.errors.items ?? remind.errors.customer_id ?? Object.entries(remind.errors).find(([k]) => k.startsWith('items.'))?.[1] ?? null);
function openRemind(pkg, item) {
    if (!canRemind.value || !props.customer) return;
    if (pkg.expires_on && pkg.expires_on <= todayYmd.value) return; // gói hết hạn hôm nay: không còn ngày nào để hẹn dùng gói
    remindCtx.value = { pkg, item };
    remind.reset();
    remind.clearErrors();
    remind.customer_id = props.customer.id;
    remind.date = remindFromPkg.value ? addDays(todayYmd.value, Math.min(remindFromPkg.value, remindMaxDays.value)) : null;
    remind.items = [{ service_id: item.service_id, customer_package_id: pkg.id }];
    remindKey.value++;
    remindDlg.value = true;
}
function submitRemind() {
    remind.transform((d) => ({ ...d, time: d.time || null })).post(route('appointments.store'), {
        preserveScroll: true,
        onSuccess: () => (remindDlg.value = false),
    });
}

/* ---------- Lịch sử ---------- */
const histDlg = ref(false);
const hist = ref({ pkg: null, rows: [], loading: false, error: false });
async function openHistory(pkg) {
    hist.value = { pkg, rows: [], loading: true, error: false };
    histDlg.value = true;
    try {
        hist.value.rows = await getJson(route('customer_packages.history', pkg.id));
    } catch {
        hist.value.error = true;
    } finally {
        hist.value.loading = false;
    }
}
const histTitle = (r) => {
    if (r.type === 'extend') return `Gia hạn thêm ${r.quantity} ${unitLabel(r.unit)}`;
    if (r.type === 'cancel') return `Hủy gói${r.amount > 0 ? `, hoàn ${money(r.amount)}` : ''}`;
    if (r.type === 'grant') return `Tặng ${r.quantity} buổi ${r.service_name ?? ''}`;
    if (r.type === 'warranty') return `Bảo hành ${r.service_name ?? ''}`;
    return `${HIST_LABELS[r.type]} ${r.quantity} buổi ${r.service_name ?? ''}`;
};
// Người thực hiện: lượt dùng / bảo hành là nhân viên làm; hoàn tác, gia hạn, tặng buổi, hủy gói là người bấm
const performer = (r) => (['use', 'warranty'].includes(r.type) ? r.staff || r.recorded_by : r.recorded_by || r.staff);
function undoRow(row) {
    router.post(route('customer_packages.undo', row.id), {}, {
        preserveScroll: true,
        onSuccess: () => {
            clearLastUse();
            if (hist.value.pkg) openHistory(hist.value.pkg);
        },
    });
}

/* ---------- Gia hạn, tặng buổi, hủy gói (quản lý) ---------- */
const canAdjust = computed(() => can('customer_packages.adjust'));
const adjDlg = ref(null); // 'extend' | 'grant' | 'cancel'
const adjPkg = ref(null);
// ext_qty / ext_unit: gia hạn (gửi lên là quantity + unit); quantity: số buổi tặng
const adj = useForm({ ext_qty: 1, ext_unit: 'month', item_id: null, quantity: 1, refund_amount: 0, refund_method: null, reason: '' });
const grantItems = computed(() => (adjPkg.value?.items ?? []).filter((i) => i.can_grant).map((i) => ({ value: i.id, label: `${i.service_name} (còn ${i.remaining}/${i.total_qty})` })));
const canExtend = (p) => !!p.expires_at && ['active', 'expired'].includes(p.status);
const canGrant = (p) => p.status !== 'cancelled' && p.items.some((i) => i.can_grant);
const canSeeSale = computed(() => can('sales.view') && route().has('sales.show'));
const openSale = (p) => router.visit(route('sales.show', p.sale_id));

// Gia hạn tính từ hạn cũ, hoặc từ hôm nay nếu gói đã quá hạn (giống PackageService::extend)
const extendBase = computed(() => {
    const exp = adjPkg.value?.expires_on;
    return exp && exp >= todayYmd.value ? exp : todayYmd.value;
});
const extendNew = computed(() => addValidity(extendBase.value, adj.ext_qty, adj.ext_unit));
const extendError = computed(() => adj.errors.quantity || adj.errors.unit || '');
// Gói đã quá ngày hết hạn (kể cả gói đã dùng hết): tặng buổi xong vẫn phải gia hạn khách mới dùng được
const adjPastExpiry = computed(() => !!adjPkg.value?.expires_on && adjPkg.value.expires_on < todayYmd.value);

function openAdj(kind, pkg) {
    adjPkg.value = pkg;
    adj.clearErrors();
    adj.ext_qty = 1;
    adj.ext_unit = 'month';
    adj.item_id = pkg.items.find((i) => i.can_grant)?.id ?? null;
    adj.quantity = 1;
    adj.refund_amount = 0;
    adj.refund_method = props.paymentMethods[0]?.value ?? null;
    adj.reason = '';
    adjDlg.value = kind;
}
function submitAdj() {
    const kind = adjDlg.value;
    const url = route(`customer_packages.${kind}`, adjPkg.value.id);
    adj.transform((d) => {
        if (kind === 'extend') return { quantity: d.ext_qty, unit: d.ext_unit, reason: d.reason };
        if (kind === 'grant') return { item_id: d.item_id, quantity: d.quantity, reason: d.reason };
        const refund = d.refund_amount ?? 0;
        return { refund_amount: refund, refund_method: refund > 0 ? d.refund_method : null, reason: d.reason };
    }).post(url, { preserveScroll: true, onSuccess: () => (adjDlg.value = null) });
}
const adjHeader = computed(() => ({ extend: 'Gia hạn gói', grant: 'Tặng thêm buổi', cancel: 'Hủy gói và hoàn tiền' })[adjDlg.value] ?? '');

/* ---------- Bán gói ---------- */
const sellDlg = ref(false);
const sell = useForm({
    customer_id: null,
    service_package_id: null,
    sold_by: null,
    discount_type: 'amount',
    discount_value: null,
    paid_amount: null,
    payment_method: null,
    note: '',
    idempotency_key: '',
});
const templateOptions = computed(() =>
    props.templates.map((t) => {
        const type = t.type === 'combo' ? 'Combo' : 'Liệu trình';
        const name = t.name.toLowerCase().startsWith(type.toLowerCase()) ? t.name : `${type} ${t.name}`; // tên đã có chữ Combo thì không lặp
        return { value: t.id, label: `${name} · ${money(t.price)}` };
    }),
);
const tpl = computed(() => props.templates.find((t) => t.id === sell.service_package_id) ?? null);
const discountTypes = [
    { value: 'amount', label: config.value.currency_symbol || '₫' },
    { value: 'percent', label: '%' },
];
const canDiscount = computed(() => can('customer_packages.discount'));

// PrimeVue InputNumber chỉ cập nhật v-model khi rời ô: lấy giá trị ngay khi gõ để tổng tiền đổi theo
const liveDiscount = ref(null);
const livePaid = ref(null);
const paidTouched = ref(false);
watch(() => sell.discount_value, (v) => (liveDiscount.value = v), { immediate: true });
watch(() => sell.paid_amount, (v) => (livePaid.value = v), { immediate: true });

const listPrice = computed(() => tpl.value?.price ?? 0);
const discountAmount = computed(() => {
    if (!tpl.value) return 0;
    const v = Math.max(0, liveDiscount.value ?? 0);
    const d = sell.discount_type === 'percent' ? (listPrice.value * Math.min(v, 100)) / 100 : Math.min(v, listPrice.value);
    return roundTo(d);
});
const sellPrice = computed(() => roundTo(round(listPrice.value - discountAmount.value))); // làm tròn theo cài đặt cửa hàng như hóa đơn
const owed = computed(() => roundTo(Math.max(0, sellPrice.value - (livePaid.value ?? 0))));
const overPaid = computed(() => (livePaid.value ?? 0) > sellPrice.value);

// Mặc định thu đủ; người dùng sửa số thu thì không tự đổi theo nữa
watch(sellPrice, (p) => {
    if (!paidTouched.value) {
        sell.paid_amount = p;
        livePaid.value = p;
    }
});
const onPaidInput = (e) => {
    paidTouched.value = true;
    livePaid.value = e.value;
};
const onDiscountInput = (e) => (liveDiscount.value = e.value);
function setDiscountType(t) {
    if (t) sell.discount_type = t;
}

function openSell() {
    sell.clearErrors();
    sell.customer_id = props.customer.id;
    sell.service_package_id = null;
    sell.sold_by = rememberedStaff();
    sell.discount_type = 'amount';
    sell.discount_value = null;
    sell.paid_amount = null;
    sell.payment_method = props.paymentMethods[0]?.value ?? null;
    sell.note = '';
    sell.idempotency_key = newKey();
    liveDiscount.value = null;
    livePaid.value = null;
    paidTouched.value = false;
    sellDlg.value = true;
}
function submitSell() {
    if (overPaid.value) return;
    sell.transform((d) => ({
        ...d,
        discount_value: d.discount_value ?? 0,
        paid_amount: d.paid_amount ?? 0,
        payment_method: (d.paid_amount ?? 0) > 0 ? d.payment_method : null,
    })).post(route('customer_packages.store'), {
        preserveScroll: true,
        onSuccess: () => {
            sellDlg.value = false;
            tab.value = 'current';
        },
    });
}

/* ---------- Thu nợ ---------- */
const debtDlg = ref(false);
const debt = useForm({ amount: null, payment_method: null, note: '' });
const HIST_LABELS = { use: 'Dùng', reverse: 'Hoàn', warranty: 'Bảo hành', extend: 'Gia hạn', grant: 'Tặng buổi', cancel: 'Hủy gói' };
const DEBT_TYPES = { charge: 'Ghi nợ', payment: 'Thu nợ', adjust: 'Điều chỉnh' };
const methodLabel = (key) => props.paymentMethods.find((m) => m.value === key)?.label ?? '';

function openDebt() {
    debt.clearErrors();
    debt.amount = props.customer.debt_balance;
    debt.payment_method = props.paymentMethods[0]?.value ?? null;
    debt.note = '';
    debtDlg.value = true;
}
function submitDebt() {
    debt.post(route('customers.debt.store', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => (debtDlg.value = false),
    });
}
</script>

<template>
    <Head title="Gói của khách" />

    <AppLayout title="Gói của khách">
        <div class="gk-wrap">
            <!-- Tìm khách -->
            <section class="app-panel gk-search">
                <label for="gk-customer" class="gk-search-label">Khách hàng</label>
                <AutoComplete
                    v-model="query"
                    inputId="gk-customer"
                    :suggestions="suggestions"
                    optionLabel="name"
                    placeholder="Gõ tên, số điện thoại hoặc mã khách"
                    :minLength="1"
                    :delay="250"
                    showClear
                    fluid
                    autocomplete="off"
                    @complete="searchCustomers"
                    @item-select="pickCustomer"
                    @clear="onQueryClear"
                >
                    <template #option="{ option }">
                        <div class="gk-opt">
                            <strong>{{ option.name }}</strong>
                            <span class="gk-opt-sub">{{ option.code }}<template v-if="option.phone"> · {{ formatPhone(option.phone) }}</template></span>
                            <span v-if="option.debt_balance > 0" class="gk-opt-debt">Nợ {{ money(option.debt_balance) }}</span>
                            <span v-if="option.packages" class="gk-opt-own" :class="{ 'is-on': option.packages.combo + option.packages.course > 0 }">{{ ownedText(option.packages) }}</span>
                        </div>
                    </template>
                    <template #empty>Không tìm thấy khách phù hợp.</template>
                </AutoComplete>
            </section>

            <p v-if="!customer" class="gk-hint">Gõ tên, số điện thoại hoặc mã khách để xem các combo và liệu trình khách đang có.</p>

            <section v-if="!customer && attention.length" class="app-panel gk-attn" aria-labelledby="gk-attn-title">
                <h2 id="gk-attn-title" class="gk-attn-title"><i class="pi pi-exclamation-circle" aria-hidden="true" /> Cần chú ý ({{ attention.length }})</h2>
                <ul class="gk-hist">
                    <li v-for="a in attention" :key="a.package_id">
                        <div class="gk-hist-main">
                            <strong>{{ a.customer_name ?? 'Khách' }} · {{ a.name }}</strong>
                            <span class="gk-sub">{{ attentionText(a) }}</span>
                        </div>
                        <Button label="Mở" icon="pi pi-arrow-right" iconPos="right" size="small" severity="secondary" outlined @click="openCustomer(a.customer_id)" />
                    </li>
                </ul>
            </section>

            <template v-else-if="customer">
                <!-- Thông tin khách -->
                <section class="app-panel gk-cust">
                    <div class="gk-cust-main">
                        <img v-if="customer.avatar_url" :src="customer.avatar_url" alt="" class="gk-avatar" />
                        <span v-else class="gk-avatar gk-avatar-text" aria-hidden="true">{{ customer.name.charAt(0) }}</span>
                        <div class="gk-cust-text">
                            <h2 class="gk-cust-name">{{ customer.name }}</h2>
                            <span class="gk-sub">{{ customer.code }}<template v-if="customer.phone"> · {{ formatPhone(customer.phone) }}</template></span>
                        </div>
                    </div>
                    <div class="gk-cust-actions">
                        <button v-if="customer.debt_balance > 0" type="button" class="gk-debt" :disabled="!can('customers.debt')" @click="openDebt">
                            <span>Công nợ</span>
                            <strong>{{ money(customer.debt_balance) }}</strong>
                            <span v-if="can('customers.debt')" class="gk-debt-cta">Thu nợ</span>
                        </button>
                        <Button v-if="can('customer_packages.sell')" icon="pi pi-plus" label="Bán gói" @click="openSell" />
                    </div>
                </section>

                <!-- Vừa trừ buổi: hoàn tác nhanh -->
                <div v-if="lastUse" class="gk-undo" role="status">
                    <span>Vừa trừ <strong>{{ lastUse.label }}</strong>.</span>
                    <Button label="Hoàn tác" icon="pi pi-undo" size="small" severity="secondary" outlined @click="undoLast" />
                </div>

                <SelectButton v-model="tab" :options="tabOptions" optionLabel="label" optionValue="value" :allowEmpty="false" class="gk-tabs" aria-label="Lọc gói" />

                <p v-if="!shown.length" class="gk-hint">
                    <template v-if="!packages.length">Khách chưa có combo hoặc liệu trình nào.</template>
                    <template v-else-if="tab === 'current'">Khách không còn gói nào đang dùng.</template>
                    <template v-else>Chưa có gói nào đã kết thúc.</template>
                </p>

                <div class="gk-grid">
                    <article v-for="p in shown" :key="p.id" class="app-panel gk-card" :class="{ 'gk-card-off': !p.can_use && p.status !== 'warranty' }">
                        <header class="gk-card-head">
                            <div class="gk-card-title">
                                <h3>{{ p.name }}</h3>
                                <span class="gk-sub">{{ p.type === 'combo' ? 'Combo' : 'Liệu trình' }} · {{ p.code }} · mua {{ fmtDate(p.purchased_at) }}</span>
                            </div>
                            <Tag :value="p.status_label" :severity="STATUS_SEVERITY[p.status]" />
                        </header>

                        <p class="gk-meta" :class="{ 'gk-meta-warn': expirySoon(p), 'gk-meta-bad': p.status === 'expired' }">
                            <i class="pi pi-clock" aria-hidden="true" /> {{ expiryText(p) }}
                        </p>
                        <p v-if="warrantyText(p)" class="gk-meta"><i class="pi pi-shield" aria-hidden="true" /> {{ warrantyText(p) }}</p>

                        <ul class="gk-items">
                            <li v-for="i in p.items" :key="i.id" class="gk-item">
                                <div class="gk-item-info">
                                    <strong>{{ i.service_name }}</strong>
                                    <span v-if="i.unlimited" class="gk-sub">Không giới hạn số lần · đã dùng {{ i.used_qty }}</span>
                                    <span v-else class="gk-sub">Còn {{ i.remaining }}/{{ i.total_qty }} buổi</span>
                                    <div v-if="!i.unlimited" class="gk-bar" role="progressbar" :aria-valuenow="i.used_qty" aria-valuemin="0" :aria-valuemax="i.total_qty" :aria-label="`Đã dùng ${i.used_qty} trên ${i.total_qty}`">
                                        <span :style="{ width: progress(i) + '%' }" />
                                    </div>
                                </div>
                                <Button
                                    v-if="p.can_warranty && can('customer_packages.use')"
                                    label="Bảo hành"
                                    icon="pi pi-shield"
                                    severity="info"
                                    :aria-label="`Ghi lượt bảo hành ${i.service_name}`"
                                    @click="openUse(p, i, true)"
                                />
                                <Button
                                    v-else-if="can('customer_packages.use')"
                                    label="Dùng"
                                    icon="pi pi-check"
                                    :disabled="!i.can_use"
                                    :aria-label="`Dùng một buổi ${i.service_name}`"
                                    @click="openUse(p, i)"
                                />
                            </li>
                        </ul>

                        <footer class="gk-card-foot">
                            <span class="gk-sub">
                                Giá bán {{ money(p.price) }}
                                <template v-if="p.discount_amount > 0"> (giảm {{ money(p.discount_amount) }})</template>
                                <template v-if="p.debt_amount > 0"> · nợ lúc mua {{ money(p.debt_amount) }}</template>
                            </span>
                            <div class="gk-foot-actions">
                                <template v-if="canAdjust">
                                    <Button v-if="canExtend(p)" label="Gia hạn" icon="pi pi-calendar-plus" text size="small" severity="secondary" @click="openAdj('extend', p)" />
                                    <Button v-if="canGrant(p)" label="Tặng buổi" icon="pi pi-gift" text size="small" severity="secondary" @click="openAdj('grant', p)" />
                                    <Button v-if="p.status !== 'cancelled'" label="Hủy gói" icon="pi pi-times-circle" text size="small" severity="danger" @click="openAdj('cancel', p)" />
                                </template>
                                <Button v-if="p.sale_id && canSeeSale" label="Hóa đơn" icon="pi pi-receipt" text size="small" severity="secondary" @click="openSale(p)" />
                                <Button label="Lịch sử" icon="pi pi-history" text size="small" severity="secondary" @click="openHistory(p)" />
                            </div>
                        </footer>
                    </article>
                </div>
            </template>
        </div>

        <!-- Xác nhận trừ buổi -->
        <AppDialog v-model:visible="useDlg" :header="useCtx.warranty ? 'Bảo hành' : 'Trừ buổi'" :style="{ width: '28rem' }" :breakpoints="{ '640px': '94vw' }">
            <form v-if="useCtx.item" novalidate @submit.prevent="submitUse">
                <p v-if="useCtx.warranty" class="gk-confirm">
                    Ghi một lượt bảo hành <strong>{{ useCtx.item.service_name }}</strong> của <strong>{{ useCtx.pkg.name }}</strong> (không trừ buổi, không tính hoa hồng).
                </p>
                <p v-else class="gk-confirm">
                    Trừ <strong>{{ useForm_.quantity || 1 }} buổi {{ useCtx.item.service_name }}</strong> của <strong>{{ useCtx.pkg.name }}</strong>
                    <template v-if="useRemainingAfter !== null"> (còn {{ useCtx.item.remaining }} → {{ useRemainingAfter }})</template>
                    <template v-else> (không giới hạn số lần)</template>.
                </p>

                <div class="field">
                    <label for="gk-staff">Nhân viên thực hiện <span class="app-req" aria-hidden="true">*</span></label>
                    <Select v-model="useForm_.staff_id" inputId="gk-staff" :options="staffOptions" optionLabel="label" optionValue="value" placeholder="Chọn nhân viên" filter fluid aria-required="true" :invalid="!!useForm_.errors.staff_id" />
                    <small v-if="useForm_.errors.staff_id" class="field-error">{{ useForm_.errors.staff_id }}</small>
                </div>

                <div v-if="!useCtx.warranty" class="field">
                    <label for="gk-qty">Số buổi</label>
                    <InputNumber v-model="useForm_.quantity" inputId="gk-qty" :min="1" :max="useCtx.item.remaining ?? 100" :useGrouping="false" showButtons fluid :invalid="!!useForm_.errors.quantity" />
                    <small v-if="useForm_.errors.quantity" class="field-error">{{ useForm_.errors.quantity }}</small>
                </div>

                <div class="field">
                    <label for="gk-use-note">Ghi chú</label>
                    <InputText id="gk-use-note" v-model="useForm_.note" maxlength="500" autocomplete="off" fluid />
                </div>
                <small v-if="useForm_.errors.item_id" class="field-error">{{ useForm_.errors.item_id }}</small>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined @click="useDlg = false" />
                    <Button type="submit" :label="useCtx.warranty ? 'Xác nhận bảo hành' : 'Xác nhận trừ buổi'" icon="pi pi-check" :loading="useForm_.processing" />
                </div>
            </form>
        </AppDialog>

        <!-- Đặt lịch nhắc sau khi dùng gói -->
        <AppDialog v-model:visible="remindDlg" header="Đặt lịch nhắc khách?" :style="{ width: '30rem' }" :breakpoints="{ '640px': '96vw' }">
            <form v-if="remindCtx.item && customer" novalidate @submit.prevent="submitRemind">
                <p class="gk-confirm">
                    <strong>{{ customer.name }}</strong> vừa dùng <strong>{{ remindCtx.item.service_name }}</strong> ({{ remindCtx.pkg.name }}).
                    Hẹn khách quay lại lần sau?
                    <template v-if="remindCtx.pkg.expires_on"> Gói dùng được đến hết <strong>{{ formatYmd(remindCtx.pkg.expires_on) }}</strong>.</template>
                </p>

                <div class="field">
                    <DateAfterPicker
                        :key="remindKey"
                        v-model="remind.date"
                        :today="todayYmd"
                        :presets="remindPresets"
                        initialMode="days"
                        :maxDays="remindMaxDays"
                        idPrefix="gk-remind"
                        label="Hẹn lại"
                        required
                        :invalid="!!remindError"
                    />
                    <small v-if="remindError" class="field-error">{{ remindError }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="gk-remind-time">Giờ hẹn
                        <template #help>Để trống nếu chưa hẹn giờ cụ thể.</template>
                    </FieldLabel>
                    <div class="gk-time"><TimeSelect v-model="remind.time" inputId="gk-remind-time" :invalid="!!remind.errors.time" /></div>
                    <small v-if="remind.errors.time" class="field-error">{{ remind.errors.time }}</small>
                </div>

                <div class="dialog-actions">
                    <Button type="button" label="Không, cảm ơn" severity="secondary" outlined @click="remindDlg = false" />
                    <Button type="submit" label="Đặt lịch nhắc" icon="pi pi-bell" :loading="remind.processing" :disabled="!remind.date" />
                </div>
            </form>
        </AppDialog>

        <!-- Lịch sử dùng -->
        <AppDialog v-model:visible="histDlg" :header="`Lịch sử: ${hist.pkg?.name ?? ''}`" :style="{ width: '38rem' }" :breakpoints="{ '640px': '94vw' }">
            <p v-if="hist.loading" class="gk-hint">Đang tải...</p>
            <p v-else-if="hist.error" class="gk-hint">Không tải được lịch sử. Vui lòng thử lại.</p>
            <p v-else-if="!hist.rows.length" class="gk-hint">Chưa dùng buổi nào.</p>
            <ul v-else class="gk-hist">
                <li v-for="r in hist.rows" :key="r.key" :class="{ 'gk-hist-off': r.reversed }">
                    <div class="gk-hist-main">
                        <span class="gk-hist-title"><strong>{{ histTitle(r) }}</strong><Tag v-if="r.reversed" value="Đã hoàn" severity="secondary" /></span>
                        <span class="gk-sub gk-hist-sub"><span>{{ fmtTime(r.used_at) }}</span><span v-if="performer(r)">Thực hiện: {{ performer(r) }}</span></span>
                        <span v-if="r.note" class="gk-sub">{{ ['extend', 'grant', 'cancel'].includes(r.type) ? 'Lý do' : 'Ghi chú' }}: {{ r.note }}</span>
                    </div>
                    <Button v-if="r.can_undo" label="Hoàn tác" icon="pi pi-undo" size="small" severity="secondary" outlined @click="undoRow(r)" />
                </li>
            </ul>
            <p class="gk-sub gk-hist-note">Người vừa bấm hoàn tác được trong {{ undoWindow }} phút. Sau đó chỉ quản lý hoàn được.</p>
        </AppDialog>

        <!-- Gia hạn / tặng buổi / hủy gói -->
        <AppDialog :visible="!!adjDlg" :header="adjHeader" :style="{ width: '30rem' }" :breakpoints="{ '640px': '94vw' }" @update:visible="(v) => !v && (adjDlg = null)">
            <form v-if="adjDlg && adjPkg" novalidate @submit.prevent="submitAdj">
                <p class="gk-confirm">Gói <strong>{{ adjPkg.name }}</strong> ({{ adjPkg.code }}).</p>

                <div v-if="adjDlg === 'extend'" class="field">
                    <FieldLabel for="gk-adj-ext">Gia hạn thêm <span class="app-req" aria-hidden="true">*</span>
                        <template #help>
                            Tính từ hạn hiện tại ({{ formatYmd(adjPkg.expires_on) }}), hoặc từ hôm nay nếu gói đã quá hạn.
                            Theo tháng: hạn 31/01 thêm 1 tháng thành 28/02 (tháng sau không có ngày đó thì lấy ngày cuối tháng).
                        </template>
                    </FieldLabel>
                    <DurationInput v-model="adj.ext_qty" v-model:unit="adj.ext_unit" inputId="gk-adj-ext" required :invalid="!!extendError" />
                    <small v-if="extendError" class="field-error">{{ extendError }}</small>
                    <p v-else-if="extendNew" class="gk-ext-result" aria-live="polite"><i class="pi pi-calendar" aria-hidden="true" /> Hạn mới: {{ longDate(extendNew) }}</p>
                </div>

                <template v-if="adjDlg === 'grant'">
                    <p v-if="adjPastExpiry" class="gk-sub gk-warn" role="alert">
                        Gói đã hết hạn ngày {{ formatYmd(adjPkg.expires_on) }}: tặng buổi xong cần bấm Gia hạn thì khách mới dùng được.
                    </p>
                    <div class="field">
                        <label for="gk-adj-item">Dịch vụ <span class="app-req" aria-hidden="true">*</span></label>
                        <Select v-model="adj.item_id" inputId="gk-adj-item" :options="grantItems" optionLabel="label" optionValue="value" fluid :invalid="!!adj.errors.item_id" />
                        <small v-if="adj.errors.item_id" class="field-error">{{ adj.errors.item_id }}</small>
                    </div>
                    <div class="field">
                        <label for="gk-adj-qty">Số buổi tặng <span class="app-req" aria-hidden="true">*</span></label>
                        <InputNumber v-model="adj.quantity" inputId="gk-adj-qty" :min="1" :max="100" :useGrouping="false" showButtons fluid :invalid="!!adj.errors.quantity" />
                        <small v-if="adj.errors.quantity" class="field-error">{{ adj.errors.quantity }}</small>
                    </div>
                </template>

                <template v-if="adjDlg === 'cancel'">
                    <p class="gk-sub gk-warn">
                        Hủy gói là không hoàn tác được. Chi tiêu của khách giảm {{ money(adjPkg.price) }}. Công nợ lúc mua (nếu có) không tự xóa.
                    </p>
                    <p v-if="adjPkg.sale_id" class="gk-sub gk-note">
                        Gói bán qua hóa đơn: hóa đơn giữ nguyên, tiền hoàn ghi ở gói và trừ vào doanh thu theo ngày hủy.
                    </p>
                    <div class="field">
                        <label for="gk-adj-refund">Số tiền hoàn lại <span class="app-req" aria-hidden="true">*</span></label>
                        <InputNumber v-model="adj.refund_amount" inputId="gk-adj-refund" :min="0" :max="adjPkg.price" :minFractionDigits="decimals" :maxFractionDigits="decimals" locale="vi-VN" fluid :invalid="!!adj.errors.refund_amount" />
                        <small v-if="adj.errors.refund_amount" class="field-error">{{ adj.errors.refund_amount }}</small>
                        <small v-else class="gk-sub">Tự nhập, tối đa bằng giá bán ({{ money(adjPkg.price) }}). Nhập 0 nếu không hoàn.</small>
                    </div>
                    <div v-if="(adj.refund_amount ?? 0) > 0" class="field">
                        <label for="gk-adj-method">Phương thức hoàn <span class="app-req" aria-hidden="true">*</span></label>
                        <Select v-model="adj.refund_method" inputId="gk-adj-method" :options="paymentMethods" optionLabel="label" optionValue="value" fluid :invalid="!!adj.errors.refund_method" />
                        <small v-if="adj.errors.refund_method" class="field-error">{{ adj.errors.refund_method }}</small>
                    </div>
                </template>

                <div class="field">
                    <label for="gk-adj-reason">Lý do <span class="app-req" aria-hidden="true">*</span></label>
                    <Textarea id="gk-adj-reason" v-model="adj.reason" rows="2" autoResize maxlength="500" fluid aria-required="true" :invalid="!!adj.errors.reason" />
                    <small v-if="adj.errors.reason" class="field-error">{{ adj.errors.reason }}</small>
                </div>

                <div class="dialog-actions">
                    <Button type="button" label="Đóng" severity="secondary" outlined @click="adjDlg = null" />
                    <Button type="submit" :label="adjDlg === 'cancel' ? 'Hủy gói' : 'Xác nhận'" :severity="adjDlg === 'cancel' ? 'danger' : undefined" :loading="adj.processing" />
                </div>
            </form>
        </AppDialog>

        <!-- Bán gói -->
        <AppDialog v-model:visible="sellDlg" header="Bán gói" :style="{ width: '36rem' }" :breakpoints="{ '640px': '94vw' }">
            <form v-if="customer" novalidate @submit.prevent="submitSell">
                <p class="gk-confirm">Bán cho <strong>{{ customer.name }}</strong>.</p>

                <div class="field">
                    <label for="gk-tpl">Combo / liệu trình <span class="app-req" aria-hidden="true">*</span></label>
                    <Select v-model="sell.service_package_id" inputId="gk-tpl" :options="templateOptions" optionLabel="label" optionValue="value" placeholder="Chọn gói để bán" filter fluid aria-required="true" :invalid="!!sell.errors.service_package_id" />
                    <small v-if="sell.errors.service_package_id" class="field-error">{{ sell.errors.service_package_id }}</small>
                    <small v-else-if="!templates.length" class="gk-sub">Chưa có combo hoặc liệu trình đang bán. Tạo ở menu Dịch vụ, mục Combo hoặc Liệu trình.</small>
                </div>

                <div v-if="tpl" class="gk-tpl">
                    <ul>
                        <li v-for="(i, idx) in tpl.items" :key="idx">{{ i.service_name }} × {{ i.quantity ?? 'không giới hạn' }}</li>
                    </ul>
                    <span class="gk-sub">
                        Hạn dùng: {{ tpl.validity_label ? tpl.validity_label + ' kể từ ngày mua' : 'không hạn' }}
                        · Bảo hành: {{ tpl.warranty_label ? tpl.warranty_label + ' sau khi dùng hết' : 'không có' }}
                    </span>
                </div>

                <div class="field">
                    <label for="gk-seller">Nhân viên bán <span class="app-req" aria-hidden="true">*</span></label>
                    <Select v-model="sell.sold_by" inputId="gk-seller" :options="staffOptions" optionLabel="label" optionValue="value" placeholder="Chọn nhân viên" filter fluid aria-required="true" :invalid="!!sell.errors.sold_by" />
                    <small v-if="sell.errors.sold_by" class="field-error">{{ sell.errors.sold_by }}</small>
                </div>

                <div v-if="canDiscount" class="field">
                    <label for="gk-discount">Giảm giá</label>
                    <div class="gk-pair">
                        <InputNumber v-model="sell.discount_value" inputId="gk-discount" :min="0" :minFractionDigits="sell.discount_type === 'percent' ? 0 : decimals" :maxFractionDigits="sell.discount_type === 'percent' ? 2 : decimals" locale="vi-VN" placeholder="0" fluid :invalid="!!sell.errors.discount_value" @input="onDiscountInput" />
                        <SelectButton :modelValue="sell.discount_type" :options="discountTypes" optionLabel="label" optionValue="value" :allowEmpty="false" aria-label="Kiểu giảm giá" @update:modelValue="setDiscountType" />
                    </div>
                    <small v-if="sell.errors.discount_value" class="field-error">{{ sell.errors.discount_value }}</small>
                </div>

                <dl v-if="tpl" class="gk-sum">
                    <div><dt>Giá gói</dt><dd>{{ money(listPrice) }}</dd></div>
                    <div v-if="discountAmount > 0"><dt>Giảm giá</dt><dd>− {{ money(discountAmount) }}</dd></div>
                    <div class="gk-sum-total"><dt>Khách phải trả</dt><dd>{{ money(sellPrice) }}</dd></div>
                </dl>

                <div class="field">
                    <label for="gk-paid">Khách trả lúc mua</label>
                    <InputNumber v-model="sell.paid_amount" inputId="gk-paid" :min="0" :minFractionDigits="decimals" :maxFractionDigits="decimals" locale="vi-VN" placeholder="0" fluid :invalid="!!sell.errors.paid_amount || overPaid" @input="onPaidInput" />
                    <small v-if="sell.errors.paid_amount" class="field-error">{{ sell.errors.paid_amount }}</small>
                    <small v-else-if="overPaid" class="field-error">Số trả không được lớn hơn số phải trả.</small>
                    <small v-else-if="owed > 0" class="gk-owe">Còn nợ {{ money(owed) }}: sẽ ghi vào công nợ của khách.</small>
                </div>

                <div v-if="(livePaid ?? 0) > 0" class="field">
                    <label for="gk-method">Phương thức thanh toán <span class="app-req" aria-hidden="true">*</span></label>
                    <Select v-model="sell.payment_method" inputId="gk-method" :options="paymentMethods" optionLabel="label" optionValue="value" fluid :invalid="!!sell.errors.payment_method" />
                    <small v-if="sell.errors.payment_method" class="field-error">{{ sell.errors.payment_method }}</small>
                </div>

                <div class="field">
                    <label for="gk-sell-note">Ghi chú</label>
                    <Textarea id="gk-sell-note" v-model="sell.note" rows="2" autoResize maxlength="500" fluid />
                    <small class="gk-sub">Ví dụ: gói mua cho người nhà dùng.</small>
                </div>
                <small v-if="sell.errors.customer_id" class="field-error">{{ sell.errors.customer_id }}</small>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined @click="sellDlg = false" />
                    <Button type="submit" label="Bán gói" icon="pi pi-check" :loading="sell.processing" :disabled="!tpl || overPaid" />
                </div>
            </form>
        </AppDialog>

        <!-- Thu nợ -->
        <AppDialog v-model:visible="debtDlg" header="Thu nợ" :style="{ width: '32rem' }" :breakpoints="{ '640px': '94vw' }">
            <form v-if="customer" novalidate @submit.prevent="submitDebt">
                <p class="gk-confirm">Công nợ hiện tại của <strong>{{ customer.name }}</strong>: <strong>{{ money(customer.debt_balance) }}</strong>.</p>

                <div class="field">
                    <label for="gk-debt-amount">Số tiền thu <span class="app-req" aria-hidden="true">*</span></label>
                    <InputNumber v-model="debt.amount" inputId="gk-debt-amount" :min="0" :max="customer.debt_balance" :minFractionDigits="decimals" :maxFractionDigits="decimals" locale="vi-VN" fluid aria-required="true" :invalid="!!debt.errors.amount" />
                    <small v-if="debt.errors.amount" class="field-error">{{ debt.errors.amount }}</small>
                </div>
                <div class="field">
                    <label for="gk-debt-method">Phương thức thanh toán <span class="app-req" aria-hidden="true">*</span></label>
                    <Select v-model="debt.payment_method" inputId="gk-debt-method" :options="paymentMethods" optionLabel="label" optionValue="value" fluid :invalid="!!debt.errors.payment_method" />
                    <small v-if="debt.errors.payment_method" class="field-error">{{ debt.errors.payment_method }}</small>
                </div>
                <div class="field">
                    <label for="gk-debt-note">Ghi chú</label>
                    <InputText id="gk-debt-note" v-model="debt.note" maxlength="500" autocomplete="off" fluid />
                </div>

                <ul v-if="debtEntries.length" class="gk-hist gk-debt-hist">
                    <li v-for="e in debtEntries" :key="e.id">
                        <div class="gk-hist-main">
                            <strong>{{ DEBT_TYPES[e.type] ?? e.type }} {{ money(Math.abs(e.amount)) }}</strong>
                            <span class="gk-sub">{{ fmtTime(e.created_at) }}<template v-if="e.payment_method"> · {{ methodLabel(e.payment_method) }}</template> · còn nợ {{ money(e.balance_after) }}</span>
                            <span v-if="e.note" class="gk-sub">{{ e.note }}</span>
                        </div>
                    </li>
                </ul>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined @click="debtDlg = false" />
                    <Button type="submit" label="Thu nợ" icon="pi pi-check" :loading="debt.processing" :disabled="!debt.amount" />
                </div>
            </form>
        </AppDialog>
    </AppLayout>
</template>
