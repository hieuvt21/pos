<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Drawer from 'primevue/drawer';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import AppPaginator from '@/Components/AppPaginator.vue';
import ViewSwitch from '@/Components/ViewSwitch.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useListView } from '@/composables/useListView';
import { useMedia } from '@/composables/useMedia';
import HelpTip from '@/Components/HelpTip.vue';
import PeriodBar from '@/Components/PeriodBar.vue';
import { useMoney } from '@/composables/useMoney';
import { usePermission } from '@/composables/usePermission';
import { formatPhone } from '@/utils/phone';
import { formatYmd, relativeDay, toYmd } from '@/utils/date';
import PackageDetail from './Partials/PackageDetail.vue';
import SaleDetail from './Partials/SaleDetail.vue';
import SaleFilters from './Partials/SaleFilters.vue';
import TypeTag from './Partials/TypeTag.vue';
import { keepTurn, typeLabel } from './Partials/types';
import './sales.css';

// Trang Hóa đơn: chọn kỳ, tìm, lọc; tab Hóa đơn / Mặt hàng đã bán. Bộ lọc nằm trên địa chỉ trang (SaleSearch::normalize).
// Danh sách hóa đơn xen thêm lượt sử dụng, bảo hành combo / liệu trình (0 đồng, không tính vào số tổng).
const props = defineProps({
    tab: { type: String, default: 'invoices' },
    filters: { type: Object, required: true },
    period: { type: Object, required: true }, // Period::toArray() hoặc { key: 'all' }
    today: { type: String, required: true },
    maxDays: { type: Number, default: 366 },
    labels: { type: Object, required: true }, // { seller, customer: {name, phone}, item }
    options: { type: Object, required: true }, // { staff, methods }
    can: { type: Object, required: true }, // { report, cost, return }
    summary: { type: Object, required: true }, // { count, total, paid, debt, returned }
    extras: { type: Object, default: null }, // { uses, sold, sold_total }: các dòng không phải hóa đơn (tab invoices)
    sales: { type: Object, default: null }, // phân trang hóa đơn và lượt sử dụng gói (tab invoices)
    items: { type: Object, default: null }, // phân trang mặt hàng (tab items)
});

const { on } = useFeatures();
const { can: allowed } = usePermission();
const { money } = useMoney();
const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const two = (n) => String(n).padStart(2, '0');

/* ---------------- Khổ màn hình ---------------- */
const wide = useMedia('(min-width: 1024px)'); // ô lọc hiện sẵn
const roomy = useMedia('(min-width: 768px)'); // đủ chỗ cho panel xem nhanh
const { view, canSwitch, showTable } = useListView('sales'); // danh sách / thẻ, dùng chung 2 tab

/* ---------------- Bộ lọc ---------------- */
const STATUS_LABEL = { debt: 'Có ghi nợ', returned: 'Có trả hàng' };
const SORTS = [
    { value: 'new', label: 'Mới nhất' },
    { value: 'total', label: 'Tổng tiền cao nhất' },
];
const KINDS = [
    { value: null, label: 'Tất cả' },
    { value: 'sale', label: 'Mua hàng' },
    { value: 'use', label: 'Sử dụng' },
    { value: 'warranty', label: 'Bảo hành' },
];
const BLANK = { seller: null, customer: null, customer_label: null, item: null, item_label: null, type: null, method: null, status: null };

const fromProps = () => ({
    seller: props.filters.seller,
    customer: props.filters.customer,
    customer_label: props.filters.customer === 'walkin' ? 'Khách lẻ' : (props.labels.customer?.name ?? null),
    item: props.filters.item,
    item_label: props.labels.item ?? null,
    type: props.filters.type,
    method: props.filters.method,
    status: props.filters.status,
});
const f = ref(fromProps());
const search = ref(props.filters.q ?? '');
const sort = ref(props.filters.sort ?? 'new');
const kind = ref(props.filters.kind ?? null);
watch(
    () => [props.filters, props.labels],
    () => {
        f.value = fromProps();
        search.value = props.filters.q ?? '';
        sort.value = props.filters.sort ?? 'new';
        kind.value = props.filters.kind ?? null;
    },
);

function periodParams(p) {
    if (p.period === 'custom' || p.key === 'custom') return { period: 'custom', from: p.from, to: p.to };
    const key = p.period ?? p.key;
    return key === 'today' ? {} : { period: key };
}

/** Tham số gửi server: bỏ giá trị trống / mặc định để địa chỉ trang gọn. */
function params(over = {}) {
    const base = {
        ...periodParams(props.period),
        q: search.value.trim(),
        seller: f.value.seller,
        customer: f.value.customer,
        item: f.value.item,
        type: f.value.type,
        method: f.value.method,
        status: f.value.status,
        kind: kind.value,
        sort: sort.value === 'new' ? null : sort.value,
        tab: props.tab === 'invoices' ? null : props.tab,
        per_page: (props.sales ?? props.items)?.per_page === 15 ? null : (props.sales ?? props.items)?.per_page,
    };
    const merged = { ...base, ...over };
    if (over.period) {
        delete merged.from;
        delete merged.to;
        Object.assign(merged, periodParams(over));
        if (over.period === 'today') delete merged.period;
    }
    return Object.fromEntries(Object.entries(merged).filter(([, v]) => v !== null && v !== undefined && v !== ''));
}

const loading = ref(false);
function visit(over = {}) {
    router.get(route('sales.index'), params(over), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['tab', 'filters', 'period', 'today', 'labels', 'summary', 'extras', 'sales', 'items', 'can'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

// Ghi lại địa chỉ danh sách (kèm bộ lọc) để trang chi tiết bấm "Về danh sách" quay đúng chỗ
const remember = () => sessionStorage.setItem('pos.sales.list', window.location.pathname + window.location.search);
remember();
const offNavigate = router.on('navigate', (e) => e.detail.page.component === 'Sales/Index' && remember());
onBeforeUnmount(offNavigate);

let timer = null;
function onSearch() {
    clearTimeout(timer);
    timer = setTimeout(() => visit(), 350);
}
onBeforeUnmount(() => clearTimeout(timer));

const onPeriod = (p) => visit(p);
function onFilters(v) {
    f.value = v;
    visit();
}
function setSort(v) {
    sort.value = v;
    visit();
}
function setKind(v) {
    if (v === kind.value) return;
    kind.value = v;
    visit();
}
const switchTab = (t) => t !== props.tab && visit({ tab: t === 'invoices' ? null : t });

// Nhãn bộ lọc đang bật (lấy từ server để luôn đúng tên)
const chips = computed(() => {
    const out = [];
    const fl = props.filters;
    if (fl.seller) out.push({ key: 'seller', label: `Nhân viên: ${props.labels.seller}` });
    if (fl.customer) out.push({ key: 'customer', label: `Khách: ${fl.customer === 'walkin' ? 'Khách lẻ' : props.labels.customer?.name}` });
    if (fl.item) out.push({ key: 'item', label: `Mặt hàng: ${props.labels.item}` });
    if (fl.type) out.push({ key: 'type', label: fl.type === 'package' ? 'Combo / liệu trình' : typeLabel(fl.type) });
    if (fl.method) out.push({ key: 'method', label: props.options.methods.find((m) => m.value === fl.method)?.label ?? fl.method });
    if (fl.status) out.push({ key: 'status', label: STATUS_LABEL[fl.status] });
    return out;
});
function clearChip(key) {
    f.value = { ...f.value, [key]: null, ...(key === 'customer' ? { customer_label: null } : {}), ...(key === 'item' ? { item_label: null } : {}) };
    visit();
}
function clearAll() {
    f.value = { ...BLANK };
    search.value = '';
    kind.value = null;
    visit();
}

// Điện thoại / máy tính bảng dọc: bộ lọc trong ngăn kéo, bấm "Xem kết quả" mới áp dụng
const sheet = ref(false);
const draft = ref({ ...BLANK });
function openSheet() {
    draft.value = { ...f.value };
    sheet.value = true;
}
function applySheet() {
    f.value = { ...draft.value };
    sheet.value = false;
    visit();
}

const rangeText = computed(() => {
    const p = props.period;
    if (p.key === 'all') return 'Mọi ngày';
    return p.from === p.to ? formatYmd(p.from) : `${formatYmd(p.from)} – ${formatYmd(p.to)}`;
});

/* ---------------- Danh sách ---------------- */
const page = computed(() => (props.tab === 'items' ? props.items : props.sales) ?? { data: [], current_page: 1, per_page: 15, total: 0 });
const first = computed(() => (page.value.current_page - 1) * page.value.per_page);
function onPage(e) {
    const changed = e.rows !== page.value.per_page;
    visit({ per_page: e.rows === 15 ? null : e.rows, page: changed ? null : e.page + 1 });
}

function timeText(iso) {
    const d = new Date(iso);
    const hm = `${two(d.getHours())}:${two(d.getMinutes())}`;
    if (toYmd(d) === props.today) return hm;
    const year = d.getFullYear() === new Date().getFullYear() ? '' : `/${d.getFullYear()}`;
    return `${hm} · ${two(d.getDate())}/${two(d.getMonth() + 1)}${year}`;
}
const hm = (iso) => {
    const d = new Date(iso);
    return `${two(d.getHours())}:${two(d.getMinutes())}`;
};
const unitOf = (i) => i.unit || (i.type === 'product' ? '' : 'lượt');
const itemsText = (s) => (s.items.length ? s.items.join(', ') + (s.items_more ? ` +${s.items_more}` : '') : '—');

// Đưa hóa đơn và lượt sử dụng / bảo hành / gói bán trước đây về cùng một dạng dòng
const KIND_PILL = { use: 'Sử dụng', warranty: 'Bảo hành' };
const rows = computed(() =>
    (props.sales?.data ?? []).map((r) =>
        r.kind === 'invoice'
            ? { ...r, at: r.sold_at, staff: r.seller, amount: r.total, text: itemsText(r) }
            : { ...r, at: r.happened_at, text: KIND_PILL[r.kind] ? keepTurn(r.title) : r.title, tags: [r.tag], methods: r.method ? [r.method] : [] },
    ),
);

// Thẻ trên điện thoại: nhóm theo ngày khi xếp mới nhất
const groups = computed(() => {
    if (sort.value !== 'new') return [{ key: 'all', label: null, rows: rows.value }];
    const out = [];
    for (const s of rows.value) {
        const ymd = toYmd(new Date(s.at));
        let g = out[out.length - 1];
        if (!g || g.key !== ymd) {
            const rel = relativeDay(ymd, props.today);
            g = { key: ymd, label: rel === 'Hôm nay' || rel === 'Hôm qua' ? `${rel} · ${formatYmd(ymd)}` : `${rel}, ${formatYmd(ymd)}`, rows: [] };
            out.push(g);
        }
        g.rows.push(s);
    }
    return out;
});

const hasFilter = computed(() => chips.value.length > 0 || !!props.filters.q || !!props.filters.kind);
const emptyText = computed(() =>
    props.tab === 'items'
        ? 'Không có mặt hàng nào được bán theo bộ lọc này.'
        : KIND_PILL[props.filters.kind]
          ? `Không có lượt ${KIND_PILL[props.filters.kind].toLowerCase()} gói nào trong kỳ này.`
          : hasFilter.value
          ? 'Không có hóa đơn nào khớp bộ lọc trong kỳ này.'
          : 'Chưa có hóa đơn nào trong kỳ này.',
);

const printSale = (id) => window.open(route('sales.print', { sale: id, auto: 1 }), '_blank', 'noopener');
function showItemInvoices(row) {
    f.value = { ...f.value, item: row.key, item_label: row.name };
    kind.value = null;
    visit({ tab: null });
}

/* ---------------- Xem nhanh ---------------- */
const STATUS_TEXT = { partial_return: 'Trả một phần', returned: 'Đã trả hàng' };
// `key` = khóa của dòng đang xem ("invoice:5", "use:12"...); `type`: 'sale' | 'package' (nội dung khác nhau)
const preview = reactive({ open: false, key: null, type: 'sale', useId: null, title: '', loading: false, data: null, error: '' });
async function load(key, type, url, extra = {}) {
    Object.assign(preview, { open: true, key, type, useId: null, title: '', loading: true, data: null, error: '', ...extra });
    try {
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        if (preview.key === key) preview.data = data;
    } catch {
        if (preview.key === key) preview.error = `Không tải được ${type === 'sale' ? 'hóa đơn' : 'thông tin gói'}. Thử lại sau.`;
    } finally {
        if (preview.key === key) preview.loading = false;
    }
}
function openSale(id) {
    if (!roomy.value) {
        router.visit(route('sales.show', id)); // điện thoại: mở trang riêng, đọc thoải mái hơn
        return;
    }
    load(`invoice:${id}`, 'sale', route('sales.preview', id));
}
function openRow(row) {
    if (row.kind === 'invoice') openSale(row.id);
    else load(row.key, 'package', route('sales.package', row.package_id), { title: row.code, useId: row.kind === 'sold' ? null : row.id });
}
watch(
    () => preview.open,
    (open) => !open && (preview.key = null),
);
const canReturnPreview = computed(() => {
    if (preview.type !== 'sale') return false;
    const d = preview.data;
    return !!d?.can_return && d.sale.status !== 'returned' && d.sale.lines.some((l) => l.type !== 'package');
});
const rowClass = (row) => (row.key === preview.key ? 'is-active' : '');
</script>

<template>
    <Head title="Hóa đơn" />

    <AppLayout title="Hóa đơn">
        <!-- Kỳ + tìm + lọc -->
        <section class="app-panel sl-head" aria-label="Tìm và lọc hóa đơn">
            <div class="sl-head-row">
                <PeriodBar :period="period" :today="today" :maxDays="maxDays" :presets="['today', 'yesterday', '7d', 'month', 'last_month', 'custom', 'all']" idPrefix="sl" @change="onPeriod" />
                <span v-if="period.key !== 'all'" class="sl-range"><i class="pi pi-calendar" aria-hidden="true" /> {{ rangeText }}</span>
            </div>

            <div class="sl-head-row">
                <IconField class="sl-search">
                    <InputIcon class="pi pi-search" />
                    <InputText v-model="search" placeholder="Mã HĐ, tên, SĐT" aria-label="Tìm hóa đơn" fluid @input="onSearch" />
                </IconField>
                <Button
                    v-if="!wide"
                    icon="pi pi-filter"
                    :label="chips.length ? `Bộ lọc (${chips.length})` : 'Bộ lọc'"
                    :severity="chips.length ? undefined : 'secondary'"
                    :outlined="!chips.length"
                    @click="openSheet"
                />
            </div>

            <SaleFilters v-if="wide" :modelValue="f" :options="options" :canReport="can.report" @update:modelValue="onFilters" />

            <div v-if="chips.length || filters.q" class="sl-chips">
                <button v-for="c in chips" :key="c.key" type="button" class="sl-chip" :aria-label="`Bỏ lọc ${c.label}`" @click="clearChip(c.key)">
                    {{ c.label }} <i class="pi pi-times" aria-hidden="true" />
                </button>
                <button type="button" class="sl-chip-clear" @click="clearAll">Xóa bộ lọc</button>
            </div>
        </section>

        <!-- Số tổng theo bộ lọc -->
        <section class="sl-stats" :class="{ 'is-loading': loading }" aria-label="Tổng theo bộ lọc">
            <div class="app-panel sl-stat">
                <small>
                    Số hóa đơn
                    <HelpTip v-if="extras && on('packages')" label="Cách đếm hóa đơn">
                        Chỉ đếm hóa đơn mua hàng. Lượt sử dụng, bảo hành combo và liệu trình có trong danh sách nhưng không tính vào các số tổng.
                        <template v-if="extras.sold"> Gói bán trực tiếp là gói bán ở trang Gói của khách khi trang này chưa lập hóa đơn ({{ money(extras.sold_total) }}), cũng không tính vào số tổng.</template>
                    </HelpTip>
                </small>
                <strong>{{ nf.format(summary.count) }}</strong>
                <span v-if="extras?.uses" class="sl-stat-sub">và {{ nf.format(extras.uses) }} lượt dùng gói</span>
                <span v-if="extras?.sold" class="sl-stat-sub">và {{ nf.format(extras.sold) }} gói bán trực tiếp</span>
            </div>
            <div class="app-panel sl-stat">
                <small>Tổng tiền <HelpTip label="Cách tính tổng tiền">Tổng số khách phải trả của các hóa đơn trong danh sách (chưa trừ hàng đã trả lại).</HelpTip></small>
                <strong>{{ money(summary.total) }}</strong>
            </div>
            <div class="app-panel sl-stat">
                <small>Đã thu</small>
                <strong>{{ money(summary.paid) }}</strong>
            </div>
            <div class="app-panel sl-stat" :class="{ 'is-warn': summary.debt > 0 }">
                <small>Ghi nợ</small>
                <strong>{{ money(summary.debt) }}</strong>
            </div>
            <div class="app-panel sl-stat">
                <small>Đã trả hàng</small>
                <strong>{{ money(summary.returned) }}</strong>
            </div>
        </section>

        <!-- Danh sách -->
        <section class="app-panel sl-list" :class="{ 'is-loading': loading }">
            <div class="sl-list-bar">
                <div class="sl-tabs" role="tablist" aria-label="Kiểu xem">
                    <button type="button" role="tab" class="sl-tab" :class="{ 'is-on': tab === 'invoices' }" :aria-selected="tab === 'invoices'" @click="switchTab('invoices')">
                        <i class="pi pi-receipt" aria-hidden="true" /> Hóa đơn
                    </button>
                    <button
                        v-if="can.report"
                        type="button"
                        role="tab"
                        class="sl-tab"
                        :class="{ 'is-on': tab === 'items' }"
                        :aria-selected="tab === 'items'"
                        @click="switchTab('items')"
                    >
                        <i class="pi pi-box" aria-hidden="true" /> Mặt hàng đã bán
                    </button>
                </div>
                <ViewSwitch v-if="canSwitch" v-model="view" class="sl-view" />
                <div v-if="tab === 'invoices'" class="sl-sort">
                    <label for="sl-sort" class="app-sr">Sắp xếp</label>
                    <Select :modelValue="sort" inputId="sl-sort" :options="SORTS" optionLabel="label" optionValue="value" @update:modelValue="setSort" />
                </div>
                <HelpTip v-else label="Cách tính mặt hàng đã bán">
                    Cộng các dòng của những hóa đơn khớp bộ lọc, đã trừ phần khách trả lại. Lọc theo nhân viên thì chỉ tính dòng của nhân viên đó. Bấm một mặt hàng để xem các hóa đơn có mặt hàng đó.
                </HelpTip>
            </div>

            <div v-if="tab === 'invoices' && on('packages')" class="sl-kinds" role="group" aria-label="Loại phiếu">
                <button v-for="k in KINDS" :key="k.label" type="button" class="sl-kind" :class="{ 'is-on': kind === k.value }" :aria-pressed="kind === k.value" @click="setKind(k.value)">{{ k.label }}</button>
            </div>

            <!-- Trống -->
            <div v-if="!page.data.length" class="sl-empty">
                <i class="pi pi-receipt" aria-hidden="true" />
                <p>{{ emptyText }}</p>
                <Button v-if="period.key !== 'all' && hasFilter" label="Tìm trong mọi ngày" icon="pi pi-search" text @click="visit({ period: 'all' })" />
            </div>

            <!-- Tab Hóa đơn -->
            <template v-else-if="tab === 'invoices'">
                <DataTable v-if="showTable" :value="rows" dataKey="key" rowHover :rowClass="rowClass" class="sl-table" @row-click="(e) => openRow(e.data)">
                    <Column header="Hóa đơn">
                        <template #body="{ data }">
                            <span class="sl-code">{{ data.code }}</span>
                            <small class="sl-sub">{{ timeText(data.at) }}</small>
                        </template>
                    </Column>
                    <Column header="Khách hàng">
                        <template #body="{ data }">
                            <span v-if="data.customer_name">{{ data.customer_name }}</span>
                            <span v-else class="sl-muted">Khách lẻ</span>
                            <small v-if="data.customer_phone" class="sl-sub">{{ formatPhone(data.customer_phone) }}</small>
                            <small v-if="data.staff" class="sl-sub sl-narrow">NV: {{ data.staff }}</small>
                        </template>
                    </Column>
                    <Column header="Mặt hàng" bodyClass="sl-items-cell">
                        <template #body="{ data }">
                            <span class="sl-items" :class="{ 'is-title': data.kind !== 'invoice' }">{{ data.text }}</span>
                            <span class="sl-tags"><TypeTag v-for="t in data.tags" :key="t" :tag="t" /></span>
                        </template>
                    </Column>
                    <Column header="Nhân viên" headerClass="sl-wide" bodyClass="sl-wide">
                        <template #body="{ data }">{{ data.staff || '—' }}</template>
                    </Column>
                    <Column header="Thanh toán">
                        <template #body="{ data }">
                            <span class="sl-pills">
                                <span v-if="KIND_PILL[data.kind]" class="sl-pill" :class="`is-${data.kind}`">{{ KIND_PILL[data.kind] }}</span>
                                <span v-for="m in data.methods" :key="m.key" class="sl-pill" :class="`is-${m.key}`">{{ m.label }}</span>
                                <span v-if="data.debt_amount > 0" class="sl-pill is-debt">Nợ</span>
                            </span>
                        </template>
                    </Column>
                    <Column header="Tổng tiền" headerClass="sl-num" bodyClass="sl-num">
                        <template #body="{ data }">
                            <strong :class="{ 'sl-zero': KIND_PILL[data.kind] }">{{ money(data.amount) }}</strong>
                            <small v-if="data.left_text" class="sl-sub">{{ data.left_text }}</small>
                            <small v-if="STATUS_TEXT[data.status]" class="sl-sub sl-warn">{{ STATUS_TEXT[data.status] }}</small>
                            <small v-else-if="data.debt_amount > 0" class="sl-sub sl-debt">Nợ {{ money(data.debt_amount) }}</small>
                        </template>
                    </Column>
                    <Column header="" headerClass="sl-wide" bodyClass="sl-num sl-act sl-wide">
                        <template #body="{ data }">
                            <Button v-if="data.kind === 'invoice'" icon="pi pi-print" text rounded severity="secondary" :aria-label="`In hóa đơn ${data.code}`" @click.stop="printSale(data.id)" />
                        </template>
                    </Column>
                </DataTable>

                <!-- Dạng thẻ (điện thoại luôn dùng), nhóm theo ngày -->
                <div v-else class="sl-cards">
                    <section v-for="g in groups" :key="g.key" class="sl-group">
                        <h3 v-if="g.label" class="sl-day">{{ g.label }}</h3>
                        <button v-for="s in g.rows" :key="s.key" type="button" class="sl-card" :class="{ 'is-active': s.key === preview.key }" @click="openRow(s)">
                            <span class="sl-card-top">
                                <span class="sl-code">{{ s.code }}</span>
                                <strong :class="{ 'sl-zero': KIND_PILL[s.kind] }">{{ money(s.amount) }}</strong>
                            </span>
                            <span class="sl-card-sub">{{ sort === 'new' ? hm(s.at) : timeText(s.at) }} · {{ s.customer_name || 'Khách lẻ' }}<template v-if="s.staff"> · {{ s.staff }}</template></span>
                            <span class="sl-card-items" :class="{ 'is-title': s.kind !== 'invoice' }">{{ s.text }}</span>
                            <span class="sl-card-foot">
                                <TypeTag v-for="t in s.tags" :key="t" :tag="t" />
                                <span v-if="KIND_PILL[s.kind]" class="sl-pill" :class="`is-${s.kind}`">{{ KIND_PILL[s.kind] }}</span>
                                <span v-if="s.left_text" class="sl-pill">{{ s.left_text }}</span>
                                <span v-for="m in s.methods" :key="m.key" class="sl-pill" :class="`is-${m.key}`">{{ m.label }}</span>
                                <span v-if="s.debt_amount > 0" class="sl-pill is-debt">Nợ {{ money(s.debt_amount) }}</span>
                                <span v-if="STATUS_TEXT[s.status]" class="sl-pill is-return">{{ STATUS_TEXT[s.status] }}</span>
                            </span>
                        </button>
                    </section>
                </div>
            </template>

            <!-- Tab Mặt hàng đã bán -->
            <template v-else>
                <DataTable v-if="showTable" :value="items.data" dataKey="key" rowHover class="sl-table" @row-click="(e) => showItemInvoices(e.data)">
                    <Column header="Mặt hàng">
                        <template #body="{ data }">
                            <strong class="sl-item-name">{{ data.name }}</strong>
                            <small class="sl-sub sd-meta"><TypeTag :tag="data.tag" /><span v-if="data.code">{{ data.code }}</span></small>
                        </template>
                    </Column>
                    <Column header="Số lượng" headerClass="sl-num" bodyClass="sl-num">
                        <template #body="{ data }">{{ nf.format(data.qty) }} {{ unitOf(data) }}</template>
                    </Column>
                    <Column header="Số hóa đơn" headerClass="sl-num" bodyClass="sl-num">
                        <template #body="{ data }">{{ nf.format(data.invoices) }}</template>
                    </Column>
                    <Column header="Doanh thu" headerClass="sl-num" bodyClass="sl-num">
                        <template #body="{ data }"><strong>{{ money(data.revenue) }}</strong></template>
                    </Column>
                    <Column v-if="can.cost" header="Lãi gộp" headerClass="sl-num" bodyClass="sl-num">
                        <template #body="{ data }">{{ money(data.profit) }}</template>
                    </Column>
                    <Column header="" bodyClass="sl-num sl-act">
                        <template #body="{ data }">
                            <Button icon="pi pi-list" text rounded severity="secondary" :aria-label="`Xem hóa đơn có ${data.name}`" @click.stop="showItemInvoices(data)" />
                        </template>
                    </Column>
                </DataTable>

                <div v-else class="sl-cards">
                    <button v-for="i in items.data" :key="i.key" type="button" class="sl-card" @click="showItemInvoices(i)">
                        <span class="sl-card-top">
                            <strong class="sl-item-name">{{ i.name }}</strong>
                            <strong>{{ money(i.revenue) }}</strong>
                        </span>
                        <span class="sl-card-sub">
                            <TypeTag :tag="i.tag" />
                            <span>{{ nf.format(i.qty) }} {{ unitOf(i) }} · {{ i.invoices }} hóa đơn<template v-if="i.profit !== null"> · lãi {{ money(i.profit) }}</template></span>
                        </span>
                    </button>
                </div>
            </template>

            <AppPaginator :first="first" :rows="page.per_page" :total="page.total" @page="onPage" />
        </section>

        <!-- Bộ lọc trên điện thoại -->
        <Drawer v-model:visible="sheet" position="bottom" header="Bộ lọc" class="sl-sheet" :style="{ height: 'auto', maxHeight: '90vh' }">
            <SaleFilters v-model="draft" :options="options" :canReport="can.report" stacked idPrefix="sfm" />
            <div class="sl-sheet-actions">
                <Button label="Bỏ chọn" severity="secondary" text @click="draft = { ...BLANK }" />
                <Button label="Xem kết quả" icon="pi pi-check" @click="applySheet" />
            </div>
        </Drawer>

        <!-- Xem nhanh hóa đơn, hoặc gói của lượt sử dụng / bảo hành -->
        <Drawer v-model:visible="preview.open" position="right" class="sl-preview" :style="{ width: 'min(34rem, 100vw)' }">
            <template #header>
                <div class="sl-pv-head">
                    <strong>{{ preview.data?.sale?.code ?? (preview.title || 'Hóa đơn') }}</strong>
                    <Tag v-if="preview.data?.package" :value="preview.data.package.status_label" severity="secondary" />
                    <template v-if="preview.data?.sale">
                        <Tag v-if="STATUS_TEXT[preview.data.sale.status]" :value="STATUS_TEXT[preview.data.sale.status]" severity="info" />
                        <Tag v-if="preview.data.sale.debt_amount > 0" value="Có ghi nợ" severity="warn" />
                        <Tag v-else value="Đã thanh toán" severity="success" />
                    </template>
                </div>
            </template>
            <p v-if="preview.loading" class="sl-muted"><i class="pi pi-spin pi-spinner" aria-hidden="true" /> Đang tải...</p>
            <p v-else-if="preview.error" class="sl-debt">{{ preview.error }}</p>
            <PackageDetail v-else-if="preview.data?.package" :data="preview.data" :activeId="preview.useId" />
            <SaleDetail v-else-if="preview.data?.sale" :sale="preview.data.sale" :returns="preview.data.returns" compact />
            <template v-if="preview.data?.package" #footer>
                <div class="sl-pv-actions">
                    <Button v-if="preview.data.package.sale_id" icon="pi pi-receipt" label="Hóa đơn mua" outlined @click="openSale(preview.data.package.sale_id)" />
                    <Link v-if="allowed('customer_packages.view') && preview.data.customer" :href="route('customer_packages.index', { customer: preview.data.customer.id })" class="p-button sl-btn-link">
                        <i class="pi pi-ticket" aria-hidden="true" /> Mở gói của khách
                    </Link>
                </div>
            </template>
            <template v-else-if="preview.data?.sale" #footer>
                <div class="sl-pv-actions">
                    <Button icon="pi pi-print" label="In" outlined @click="printSale(preview.data.sale.id)" />
                    <Link v-if="canReturnPreview" :href="route('sales.return', preview.data.sale.id)" class="p-button p-button-outlined p-button-warn sl-btn-link">
                        <i class="pi pi-undo" aria-hidden="true" /> Trả hàng
                    </Link>
                    <Link :href="route('sales.show', preview.data.sale.id)" class="p-button sl-btn-link">
                        <i class="pi pi-external-link" aria-hidden="true" /> Mở trang chi tiết
                    </Link>
                </div>
            </template>
        </Drawer>
    </AppLayout>
</template>
