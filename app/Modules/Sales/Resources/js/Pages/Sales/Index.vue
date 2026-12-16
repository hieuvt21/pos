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
import Paginator from 'primevue/paginator';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import AppLayout from '@/Layouts/AppLayout.vue';
import HelpTip from '@/Components/HelpTip.vue';
import PeriodBar from '@/Components/PeriodBar.vue';
import { useMoney } from '@/composables/useMoney';
import { formatPhone } from '@/utils/phone';
import { formatYmd, relativeDay, toYmd } from '@/utils/date';
import SaleDetail from './Partials/SaleDetail.vue';
import SaleFilters from './Partials/SaleFilters.vue';
import './sales.css';

// Trang Hóa đơn: chọn kỳ, tìm, lọc; tab Hóa đơn / Mặt hàng đã bán. Bộ lọc nằm trên địa chỉ trang (SaleSearch::normalize).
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
    sales: { type: Object, default: null }, // phân trang hóa đơn (tab invoices)
    items: { type: Object, default: null }, // phân trang mặt hàng (tab items)
});

const { money } = useMoney();
const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const two = (n) => String(n).padStart(2, '0');

/* ---------------- Khổ màn hình ---------------- */
function useMedia(query) {
    const mq = window.matchMedia(query);
    const on = ref(mq.matches);
    const fn = (e) => (on.value = e.matches);
    mq.addEventListener('change', fn);
    onBeforeUnmount(() => mq.removeEventListener('change', fn));
    return on;
}
const wide = useMedia('(min-width: 1024px)'); // bảng + ô lọc hiện sẵn
const roomy = useMedia('(min-width: 768px)'); // đủ chỗ cho panel xem nhanh

/* ---------------- Bộ lọc ---------------- */
const TYPE_LABEL = { product: 'Sản phẩm', service: 'Dịch vụ', package: 'Combo / liệu trình' };
const TYPE_TAG = { product: 'Sản phẩm', service: 'Dịch vụ', package: 'Gói' };
const STATUS_LABEL = { debt: 'Có ghi nợ', returned: 'Có trả hàng' };
const SORTS = [
    { value: 'new', label: 'Mới nhất' },
    { value: 'total', label: 'Tổng tiền cao nhất' },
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
watch(
    () => [props.filters, props.labels],
    () => {
        f.value = fromProps();
        search.value = props.filters.q ?? '';
        sort.value = props.filters.sort ?? 'new';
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
        only: ['tab', 'filters', 'period', 'today', 'labels', 'summary', 'sales', 'items', 'can'],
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
const switchTab = (t) => t !== props.tab && visit({ tab: t === 'invoices' ? null : t });

// Nhãn bộ lọc đang bật (lấy từ server để luôn đúng tên)
const chips = computed(() => {
    const out = [];
    const fl = props.filters;
    if (fl.seller) out.push({ key: 'seller', label: `Nhân viên: ${props.labels.seller}` });
    if (fl.customer) out.push({ key: 'customer', label: `Khách: ${fl.customer === 'walkin' ? 'Khách lẻ' : props.labels.customer?.name}` });
    if (fl.item) out.push({ key: 'item', label: `Mặt hàng: ${props.labels.item}` });
    if (fl.type) out.push({ key: 'type', label: TYPE_LABEL[fl.type] });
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

// Thẻ trên điện thoại: nhóm theo ngày khi xếp mới nhất
const groups = computed(() => {
    const rows = props.sales?.data ?? [];
    if (sort.value !== 'new') return [{ key: 'all', label: null, rows }];
    const out = [];
    for (const s of rows) {
        const ymd = toYmd(new Date(s.sold_at));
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

const hasFilter = computed(() => chips.value.length > 0 || !!props.filters.q);
const emptyText = computed(() =>
    props.tab === 'items'
        ? 'Không có mặt hàng nào được bán theo bộ lọc này.'
        : hasFilter.value
          ? 'Không có hóa đơn nào khớp bộ lọc trong kỳ này.'
          : 'Chưa có hóa đơn nào trong kỳ này.',
);

const printSale = (id) => window.open(route('sales.print', { sale: id, auto: 1 }), '_blank', 'noopener');
function showItemInvoices(row) {
    f.value = { ...f.value, item: row.key, item_label: row.name };
    visit({ tab: null });
}

/* ---------------- Xem nhanh ---------------- */
const STATUS_TEXT = { partial_return: 'Trả một phần', returned: 'Đã trả hàng' };
const preview = reactive({ open: false, id: null, loading: false, data: null, error: '' });
async function openSale(row) {
    if (!roomy.value) {
        router.visit(route('sales.show', row.id));
        return;
    }
    Object.assign(preview, { open: true, id: row.id, loading: true, data: null, error: '' });
    const id = row.id;
    try {
        const res = await fetch(route('sales.preview', id), { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        if (preview.id === id) preview.data = data;
    } catch {
        if (preview.id === id) preview.error = 'Không tải được hóa đơn. Thử lại sau.';
    } finally {
        if (preview.id === id) preview.loading = false;
    }
}
watch(
    () => preview.open,
    (open) => !open && (preview.id = null),
);
const canReturnPreview = computed(() => {
    const d = preview.data;
    return !!d?.can_return && d.sale.status !== 'returned' && d.sale.lines.some((l) => l.type !== 'package');
});
const rowClass = (row) => (row.id === preview.id ? 'is-active' : '');
</script>

<template>
    <Head title="Hóa đơn" />

    <AppLayout title="Hóa đơn">
        <!-- Kỳ + tìm + lọc -->
        <section class="app-panel sl-head" aria-label="Tìm và lọc hóa đơn">
            <div class="sl-head-row">
                <PeriodBar :period="period" :today="today" :maxDays="maxDays" :presets="['today', 'yesterday', '7d', 'month', 'last_month', 'custom', 'all']" idPrefix="sl" @change="onPeriod" />
                <span class="sl-range"><i class="pi pi-calendar" aria-hidden="true" /> {{ rangeText }}</span>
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
                <small>Số hóa đơn</small>
                <strong>{{ nf.format(summary.count) }}</strong>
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
                <div v-if="tab === 'invoices'" class="sl-sort">
                    <label for="sl-sort" class="app-sr">Sắp xếp</label>
                    <Select :modelValue="sort" inputId="sl-sort" :options="SORTS" optionLabel="label" optionValue="value" @update:modelValue="setSort" />
                </div>
                <HelpTip v-else label="Cách tính mặt hàng đã bán">
                    Cộng các dòng của những hóa đơn khớp bộ lọc, đã trừ phần khách trả lại. Lọc theo nhân viên thì chỉ tính dòng của nhân viên đó. Bấm một mặt hàng để xem các hóa đơn có mặt hàng đó.
                </HelpTip>
            </div>

            <!-- Trống -->
            <div v-if="!page.data.length" class="sl-empty">
                <i class="pi pi-receipt" aria-hidden="true" />
                <p>{{ emptyText }}</p>
                <Button v-if="period.key !== 'all' && hasFilter" label="Tìm trong mọi ngày" icon="pi pi-search" text @click="visit({ period: 'all' })" />
            </div>

            <!-- Tab Hóa đơn -->
            <template v-else-if="tab === 'invoices'">
                <DataTable v-if="wide" :value="sales.data" dataKey="id" rowHover :rowClass="rowClass" class="sl-table" @row-click="(e) => openSale(e.data)">
                    <Column header="Hóa đơn">
                        <template #body="{ data }">
                            <span class="sl-code">{{ data.code }}</span>
                            <small class="sl-sub">{{ timeText(data.sold_at) }}</small>
                        </template>
                    </Column>
                    <Column header="Khách hàng">
                        <template #body="{ data }">
                            <span v-if="data.customer_name">{{ data.customer_name }}</span>
                            <span v-else class="sl-muted">Khách lẻ</span>
                            <small v-if="data.customer_phone" class="sl-sub">{{ formatPhone(data.customer_phone) }}</small>
                        </template>
                    </Column>
                    <Column header="Mặt hàng" bodyClass="sl-items-cell">
                        <template #body="{ data }"><span class="sl-items">{{ itemsText(data) }}</span></template>
                    </Column>
                    <Column header="Nhân viên">
                        <template #body="{ data }">{{ data.seller || '—' }}</template>
                    </Column>
                    <Column header="Thanh toán">
                        <template #body="{ data }">
                            <span class="sl-pills">
                                <span v-for="m in data.methods" :key="m.key" class="sl-pill" :class="`is-${m.key}`">{{ m.label }}</span>
                                <span v-if="data.debt_amount > 0" class="sl-pill is-debt">Nợ</span>
                            </span>
                        </template>
                    </Column>
                    <Column header="Tổng tiền" headerClass="sl-num" bodyClass="sl-num">
                        <template #body="{ data }">
                            <strong>{{ money(data.total) }}</strong>
                            <small v-if="STATUS_TEXT[data.status]" class="sl-sub sl-warn">{{ STATUS_TEXT[data.status] }}</small>
                            <small v-else-if="data.debt_amount > 0" class="sl-sub sl-debt">Nợ {{ money(data.debt_amount) }}</small>
                        </template>
                    </Column>
                    <Column header="" bodyClass="sl-num sl-act">
                        <template #body="{ data }">
                            <Button icon="pi pi-print" text rounded severity="secondary" :aria-label="`In hóa đơn ${data.code}`" @click.stop="printSale(data.id)" />
                        </template>
                    </Column>
                </DataTable>

                <!-- Điện thoại / máy tính bảng dọc: thẻ, nhóm theo ngày -->
                <div v-else class="sl-cards">
                    <section v-for="g in groups" :key="g.key" class="sl-group">
                        <h3 v-if="g.label" class="sl-day">{{ g.label }}</h3>
                        <button v-for="s in g.rows" :key="s.id" type="button" class="sl-card" :class="{ 'is-active': s.id === preview.id }" @click="openSale(s)">
                            <span class="sl-card-top">
                                <span class="sl-code">{{ s.code }}</span>
                                <strong>{{ money(s.total) }}</strong>
                            </span>
                            <span class="sl-card-sub">{{ sort === 'new' ? hm(s.sold_at) : timeText(s.sold_at) }} · {{ s.customer_name || 'Khách lẻ' }}<template v-if="s.seller"> · {{ s.seller }}</template></span>
                            <span class="sl-card-items">{{ itemsText(s) }}</span>
                            <span class="sl-pills">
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
                <DataTable v-if="wide" :value="items.data" dataKey="key" rowHover class="sl-table" @row-click="(e) => showItemInvoices(e.data)">
                    <Column header="Mặt hàng">
                        <template #body="{ data }">
                            <strong class="sl-item-name">{{ data.name }}</strong>
                            <small class="sl-sub"><span class="sd-type" :class="`is-${data.type}`">{{ TYPE_TAG[data.type] }}</span><template v-if="data.code"> {{ data.code }}</template></small>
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
                            <span class="sd-type" :class="`is-${i.type}`">{{ TYPE_TAG[i.type] }}</span>
                            {{ nf.format(i.qty) }} {{ unitOf(i) }} · {{ i.invoices }} hóa đơn<template v-if="i.profit !== null"> · lãi {{ money(i.profit) }}</template>
                        </span>
                    </button>
                </div>
            </template>

            <Paginator
                v-if="page.total > page.per_page || page.per_page !== 15"
                :first="first"
                :rows="page.per_page"
                :totalRecords="page.total"
                :rowsPerPageOptions="[10, 15, 30, 50, 100]"
                template="RowsPerPageDropdown PrevPageLink CurrentPageReport NextPageLink"
                currentPageReportTemplate="{first}–{last} / {totalRecords}"
                @page="onPage"
            />
        </section>

        <!-- Bộ lọc trên điện thoại -->
        <Drawer v-model:visible="sheet" position="bottom" header="Bộ lọc" class="sl-sheet" :style="{ height: 'auto', maxHeight: '90vh' }">
            <SaleFilters v-model="draft" :options="options" :canReport="can.report" stacked idPrefix="sfm" />
            <div class="sl-sheet-actions">
                <Button label="Bỏ chọn" severity="secondary" text @click="draft = { ...BLANK }" />
                <Button label="Xem kết quả" icon="pi pi-check" @click="applySheet" />
            </div>
        </Drawer>

        <!-- Xem nhanh hóa đơn -->
        <Drawer v-model:visible="preview.open" position="right" class="sl-preview" :style="{ width: 'min(34rem, 100vw)' }">
            <template #header>
                <div class="sl-pv-head">
                    <strong>{{ preview.data?.sale.code ?? 'Hóa đơn' }}</strong>
                    <template v-if="preview.data">
                        <Tag v-if="STATUS_TEXT[preview.data.sale.status]" :value="STATUS_TEXT[preview.data.sale.status]" severity="info" />
                        <Tag v-if="preview.data.sale.debt_amount > 0" value="Có ghi nợ" severity="warn" />
                        <Tag v-else value="Đã thanh toán" severity="success" />
                    </template>
                </div>
            </template>
            <p v-if="preview.loading" class="sl-muted"><i class="pi pi-spin pi-spinner" aria-hidden="true" /> Đang tải...</p>
            <p v-else-if="preview.error" class="sl-debt">{{ preview.error }}</p>
            <SaleDetail v-else-if="preview.data" :sale="preview.data.sale" :returns="preview.data.returns" compact />
            <template v-if="preview.data" #footer>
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
