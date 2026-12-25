<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Chart from 'primevue/chart';
import AppLayout from '@/Layouts/AppLayout.vue';
import HelpTip from '@/Components/HelpTip.vue';
import PeriodBar from '@/Components/PeriodBar.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { usePermission } from '@/composables/usePermission';
import { formatPhone } from '@/utils/phone';
import { formatYmd, toYmd } from '@/utils/date';
import './store.css';

// Trang Cửa hàng (trang chủ sau đăng nhập). mode 'full': báo cáo theo kỳ (quyền reports.view); 'basic': bản rút gọn.
const props = defineProps({
    mode: { type: String, required: true },
    today: { type: String, required: true },
    attention: { type: Object, required: true },
    period: { type: Object, default: null },
    maxDays: { type: Number, default: 366 },
    report: { type: Object, default: null },
    mine: { type: Object, default: null },
    recent: { type: Array, default: null },
});

const { money } = useMoney();
const { user, can } = usePermission();
const { on } = useFeatures();
const hasPackages = on('packages'); // Combo & liệu trình
const hasCommission = on('commission'); // Hoa hồng nhân viên
const full = computed(() => props.mode === 'full');

/* ---------------- Định dạng ---------------- */
const qtyFmt = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const pctFmt = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 });
const qty = (v) => qtyFmt.format(Number(v) || 0);

function compact(v) {
    const n = Number(v) || 0;
    const a = Math.abs(n);
    const f = (x) => pctFmt.format(x);
    if (a >= 1e9) return `${f(n / 1e9)} tỷ`;
    if (a >= 1e6) return `${f(n / 1e6)} tr`;
    if (a >= 1e3) return `${f(n / 1e3)}k`;
    return qtyFmt.format(n);
}

const two = (n) => String(n).padStart(2, '0');
function timeOf(iso) {
    const d = new Date(iso);
    const hm = `${two(d.getHours())}:${two(d.getMinutes())}`;
    return toYmd(d) === props.today ? hm : `${hm} ${two(d.getDate())}/${two(d.getMonth() + 1)}`;
}

/* ---------------- Chọn kỳ ---------------- */
const loading = ref(false);

function load(params, headers = {}) {
    router.get(route('dashboard'), params, {
        headers,
        preserveScroll: true,
        preserveState: true,
        replace: true,
        only: ['period', 'report', 'recent', 'attention', 'today'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

// PeriodBar phát { period, from?, to? }; "Hôm nay" là mặc định nên không ghi lên địa chỉ trang
const pick = (p) => load(p.period === 'today' ? {} : p);

function refresh() {
    const p = props.period;
    const params = p.key === 'custom' ? { period: 'custom', from: p.from, to: p.to } : p.key === 'today' ? {} : { period: p.key };
    // Gửi qua header để địa chỉ trang không giữ cờ làm mới (F5 sau đó vẫn dùng cache)
    load(params, { 'X-Report-Fresh': '1' });
}

const rangeText = computed(() => {
    const p = props.period;
    if (!p) return '';
    const cur = p.from === p.to ? formatYmd(p.from) : `${formatYmd(p.from)} – ${formatYmd(p.to)}`;
    const prev = p.prev_from === p.prev_to ? formatYmd(p.prev_from) : `${formatYmd(p.prev_from)} – ${formatYmd(p.prev_to)}`;
    return { cur, prev };
});
const updatedAt = computed(() => (props.report?.generated_at ? timeOf(props.report.generated_at) : ''));

/* ---------------- Thẻ số liệu ---------------- */
const KPI_DEFS = {
    revenue: { label: 'Doanh thu thuần', icon: 'pi pi-wallet', type: 'money', help: hasPackages ? 'Tiền bán (hóa đơn bán hàng và gói bán ở trang Gói của khách) trừ hàng trả và tiền hoàn khi hủy gói, tính theo ngày phát sinh.' : 'Tiền bán trên hóa đơn trừ hàng trả, tính theo ngày phát sinh.' },
    orders: { label: 'Số đơn bán', icon: 'pi pi-receipt', type: 'count', help: hasPackages ? 'Số hóa đơn bán hàng cộng số gói bán trực tiếp ở trang Gói của khách.' : 'Số hóa đơn đã lập trong kỳ.' },
    avg: { label: 'Trung bình mỗi đơn', icon: 'pi pi-calculator', type: 'money', help: 'Tiền bán chia cho số đơn (chưa trừ hàng trả).' },
    profit: { label: 'Lãi gộp', icon: 'pi pi-chart-line', type: 'money', help: `Doanh thu thuần trừ thuế và giá vốn hàng bán (giá vốn lúc bán, đã trừ phần hàng trả). Chưa trừ ${hasCommission ? 'hoa hồng nhân viên và các chi phí khác' : 'các chi phí khác'}. ${hasPackages ? 'Dịch vụ và gói' : 'Dịch vụ'} không có giá vốn.` },
    returns: { label: hasPackages ? 'Trả hàng & hoàn tiền' : 'Trả hàng', icon: 'pi pi-replay', type: 'money', inverse: true, help: hasPackages ? 'Tiền hàng khách trả lại và tiền hoàn khi hủy gói trong kỳ (kể cả của hóa đơn kỳ trước).' : 'Tiền hàng khách trả lại trong kỳ (kể cả của hóa đơn kỳ trước).' },
};

const kpis = computed(() =>
    Object.entries(props.report?.kpis ?? {}).map(([key, k]) => {
        const def = KPI_DEFS[key];
        const value = Number(k.value) || 0;
        const prev = Number(k.prev) || 0;
        let delta = null;
        if (prev !== 0) delta = ((value - prev) / Math.abs(prev)) * 100;
        const dir = delta === null ? (value > 0 ? 'new' : 'flat') : Math.abs(delta) < 0.05 ? 'flat' : delta > 0 ? 'up' : 'down';
        const good = dir === 'flat' || dir === 'new' ? null : (dir === 'up') !== !!def.inverse;
        return {
            key,
            ...def,
            text: def.type === 'money' ? money(value) : qty(value),
            prevText: def.type === 'money' ? money(prev) : qty(prev),
            dir,
            good,
            deltaText: dir === 'new' ? 'Mới phát sinh' : dir === 'flat' ? 'Không đổi' : `${pctFmt.format(Math.abs(delta))}%`,
            sub: key === 'profit' && props.report.kpis.revenue?.value > 0 ? `Tỷ suất ${pctFmt.format((value / props.report.kpis.revenue.value) * 100)}%` : null,
        };
    }),
);

/* ---------------- Biểu đồ ---------------- */
function cssVar(name, fallback) {
    if (typeof window === 'undefined') return fallback;
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
}

const series = computed(() => props.report?.series ?? { labels: [], revenue: [], orders: [], profit: null });
const hasSeries = computed(() => series.value.revenue.some((v) => v !== 0) || series.value.orders.some((v) => v !== 0));

const chartData = computed(() => {
    const primary = cssVar('--p-primary-500', '#14b8a6');
    const datasets = [
        { type: 'bar', label: 'Doanh thu thuần', data: series.value.revenue, backgroundColor: primary, borderRadius: 6, maxBarThickness: 36, order: 2 },
    ];
    if (series.value.profit) {
        datasets.push({ type: 'line', label: 'Lãi gộp', data: series.value.profit, borderColor: '#f59e0b', backgroundColor: '#f59e0b', borderWidth: 2, pointRadius: 2, tension: 0, order: 1 });
    }
    return { labels: series.value.labels, datasets };
});

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false }, // chú thích viết bằng HTML ở đầu thẻ (không bị cắt khi biểu đồ cuộn ngang)
        tooltip: {
            callbacks: {
                label: (ctx) => `${ctx.dataset.label}: ${money(ctx.parsed.y)}`,
                afterBody: (items) => {
                    const i = items[0]?.dataIndex;
                    return i === undefined ? '' : `Số đơn: ${series.value.orders[i]}`;
                },
            },
        },
    },
    scales: {
        x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { callback: (v) => compact(v) }, grid: { color: 'rgba(20, 35, 42, 0.08)' } },
    },
}));
// Nhiều mốc (30 ngày) trên điện thoại: cho biểu đồ rộng hơn màn hình và cuộn ngang
const chartMinWidth = computed(() => `max(100%, ${series.value.labels.length * 1.2}rem)`);
// ...và cuộn sẵn về mốc gần nhất (bên phải)
const chartScrollEl = ref(null);
function chartToEnd() {
    nextTick(() => {
        if (chartScrollEl.value) chartScrollEl.value.scrollLeft = chartScrollEl.value.scrollWidth;
    });
}
onMounted(chartToEnd);
watch(() => series.value.labels, chartToEnd);

const chartTitle = computed(() => ({ hour: 'Doanh thu theo giờ', day: 'Doanh thu theo ngày', month: 'Doanh thu theo tháng' })[series.value.bucket] ?? 'Doanh thu');

/* ---------------- Cơ cấu & thanh toán ---------------- */
function withShare(rows) {
    const total = rows.reduce((s, r) => s + Math.max(0, Number(r.amount) || 0), 0);
    return rows.map((r) => ({ ...r, pct: total > 0 ? (Math.max(0, r.amount) / total) * 100 : 0 }));
}
const mix = computed(() => withShare(props.report?.mix ?? []));
const payments = computed(() => withShare(props.report?.payments?.methods ?? []));
const categories = computed(() => {
    const rows = props.report?.top_categories ?? [];
    const max = Math.max(0, ...rows.map((r) => r.revenue));
    return rows.map((r) => ({ ...r, pct: max > 0 ? (r.revenue / max) * 100 : 0 }));
});

/* ---------------- Liên kết sang trang Hóa đơn (lọc sẵn theo kỳ đang xem) ---------------- */
const canSales = computed(() => can('sales.view') && route().has('sales.index'));
function salesLink(extra) {
    const p = props.period;
    const period = !p || p.key === 'today' ? {} : p.key === 'custom' ? { period: 'custom', from: p.from, to: p.to } : { period: p.key };
    return route('sales.index', { ...period, ...extra });
}

/* ---------------- Khách ---------------- */
const cust = computed(() => props.report?.customers ?? null);
const share = (part, whole) => (whole > 0 ? `${pctFmt.format((part / whole) * 100)}%` : '—');

/* ---------------- Cần chú ý ---------------- */
const att = computed(() => props.attention ?? {});
const hasAttention = computed(() => Object.values(att.value).some((v) => v));
const STATUS_TEXT = { partial_return: 'Trả một phần', returned: 'Đã trả hàng' };

function daysLeftText(d) {
    if (d === null || d === undefined) return null;
    return d === 0 ? 'hết hạn hôm nay' : `còn ${d} ngày`;
}

// Tự làm mới phần "hôm nay" khi để trang mở lâu (5 phút), chỉ khi tab đang hiện
let timer = null;
function startTimer() {
    timer = setInterval(() => {
        if (document.visibilityState === 'visible' && (!full.value || props.period?.key === 'today' || props.period?.to === props.today)) {
            router.reload({ only: full.value ? ['report', 'recent', 'attention'] : ['mine', 'recent', 'attention'] });
        }
    }, 300000);
}
if (typeof window !== 'undefined') startTimer();
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Cửa hàng" />

    <AppLayout title="Cửa hàng">
        <!-- ================= Bản rút gọn ================= -->
        <template v-if="!full">
            <section class="app-panel ch-hello">
                <h2>Xin chào, {{ user?.name }}</h2>
                <p v-if="can('sales.pos') || mine?.count">Hôm nay bạn đã bán <strong>{{ qty(mine?.count ?? 0) }}</strong> hóa đơn, tổng <strong>{{ money(mine?.total ?? 0) }}</strong>.</p>
                <Link v-if="can('sales.pos') && route().has('pos.index')" :href="route('pos.index')" class="p-button ch-hello-btn">
                    <i class="pi pi-desktop" aria-hidden="true" /> Mở màn bán hàng
                </Link>
                <Link v-else-if="can('tasks.work') && route().has('tasks.index')" :href="route('tasks.index')" class="p-button ch-hello-btn">
                    <i class="pi pi-wrench" aria-hidden="true" /> Xem việc được giao
                </Link>
            </section>
        </template>

        <!-- ================= Báo cáo theo kỳ ================= -->
        <template v-else>
            <section class="app-panel ch-bar" aria-label="Chọn kỳ báo cáo">
                <PeriodBar :period="period" :today="today" :maxDays="maxDays" idPrefix="ch" @change="pick" />
                <div class="ch-range">
                    <span><i class="pi pi-calendar" aria-hidden="true" /> {{ rangeText.cur }}</span>
                    <small>{{ period.compare_label }} ({{ rangeText.prev }})</small>
                </div>
                <div class="ch-refresh">
                    <small v-if="updatedAt">Cập nhật {{ updatedAt }}</small>
                    <Button icon="pi pi-refresh" severity="secondary" text rounded aria-label="Làm mới số liệu" :loading="loading" @click="refresh" />
                </div>
            </section>

            <div class="ch-kpis" :class="{ 'is-loading': loading }">
                <article v-for="k in kpis" :key="k.key" class="app-panel ch-kpi">
                    <header>
                        <span class="ch-kpi-ico"><i :class="k.icon" aria-hidden="true" /></span>
                        <span class="ch-kpi-label">{{ k.label }}</span>
                        <HelpTip :label="`Cách tính ${k.label}`">{{ k.help }}</HelpTip>
                    </header>
                    <strong class="ch-kpi-value">{{ k.text }}</strong>
                    <p class="ch-kpi-delta" :class="{ 'is-good': k.good === true, 'is-bad': k.good === false }">
                        <i v-if="k.dir === 'up'" class="pi pi-arrow-up" aria-hidden="true" />
                        <i v-else-if="k.dir === 'down'" class="pi pi-arrow-down" aria-hidden="true" />
                        <span class="app-sr">{{ k.dir === 'up' ? 'Tăng' : k.dir === 'down' ? 'Giảm' : '' }}</span>
                        {{ k.deltaText }}
                    </p>
                    <small class="ch-kpi-sub">Kỳ trước: {{ k.prevText }}</small>
                    <small v-if="k.sub" class="ch-kpi-sub">{{ k.sub }}</small>
                </article>
            </div>

            <div class="ch-grid" :class="{ 'is-loading': loading }">
                <section class="app-panel ch-card ch-span2 ch-chart-card" aria-labelledby="ch-chart-title">
                    <header class="ch-card-head">
                        <h2 id="ch-chart-title">{{ chartTitle }}</h2>
                        <ul class="ch-legend" aria-hidden="true">
                            <li><span class="ch-dot is-bar" />Doanh thu thuần</li>
                            <li v-if="series.profit"><span class="ch-dot is-line" />Lãi gộp</li>
                        </ul>
                    </header>
                    <div ref="chartScrollEl" class="ch-chart-scroll">
                        <div class="ch-chart" :style="{ minWidth: chartMinWidth }">
                            <Chart type="bar" :data="chartData" :options="chartOptions" class="ch-chart-canvas" aria-label="Biểu đồ doanh thu" />
                            <p v-if="!hasSeries" class="ch-chart-empty">Chưa có phát sinh trong kỳ này.</p>
                        </div>
                    </div>
                </section>

                <section class="app-panel ch-card" aria-labelledby="ch-mix-title">
                    <header class="ch-card-head">
                        <h2 id="ch-mix-title">Doanh thu theo nhóm</h2>
                        <HelpTip label="Cách tính doanh thu theo nhóm">Theo dòng hóa đơn, đã trừ hàng trả trong kỳ.<template v-if="hasPackages"> Combo / liệu trình gồm cả gói bán ở trang Gói của khách, trừ tiền hoàn khi hủy gói.</template> Có thể lệch vài đồng so với doanh thu thuần do làm tròn hóa đơn.</HelpTip>
                    </header>
                    <ul class="ch-meters">
                        <li v-for="m in mix" :key="m.key">
                            <div class="ch-meter-row"><span>{{ m.label }}</span><strong>{{ money(m.amount) }}</strong></div>
                            <div class="ch-meter" aria-hidden="true"><span :class="`is-${m.key}`" :style="{ width: m.pct + '%' }" /></div>
                            <small>{{ pctFmt.format(m.pct) }}%</small>
                        </li>
                    </ul>
                    <p v-if="report.package_uses" class="ch-note"><i class="pi pi-ticket" aria-hidden="true" /> {{ qty(report.package_uses) }} buổi đã làm từ gói trong kỳ (không tính vào doanh thu).</p>
                </section>

                <section class="app-panel ch-card" aria-labelledby="ch-pay-title">
                    <header class="ch-card-head">
                        <h2 id="ch-pay-title">Thanh toán</h2>
                        <HelpTip label="Cách tính thanh toán">Tiền đã thu theo phương thức<template v-if="hasPackages"> (hóa đơn bán hàng và gói bán trực tiếp)</template>. "Ghi nợ" là phần khách mua chịu trong kỳ.</HelpTip>
                    </header>
                    <ul v-if="payments.length" class="ch-meters">
                        <li v-for="m in payments" :key="m.key">
                            <div class="ch-meter-row"><span>{{ m.label }}</span><strong>{{ money(m.amount) }}</strong></div>
                            <div class="ch-meter" aria-hidden="true"><span :class="m.key === 'debt' ? 'is-debt' : 'is-pay'" :style="{ width: m.pct + '%' }" /></div>
                            <small>{{ pctFmt.format(m.pct) }}%</small>
                        </li>
                    </ul>
                    <p v-else class="ch-empty">Chưa có thu tiền trong kỳ.</p>
                    <p v-if="report.payments.refunds > 0" class="ch-note">Đã hoàn lại khách: <strong>{{ money(report.payments.refunds) }}</strong></p>
                </section>
            </div>
        </template>

        <!-- ================= Cần chú ý ================= -->
        <section v-if="hasAttention" class="ch-attention" aria-labelledby="ch-att-title">
            <h2 id="ch-att-title" class="ch-section-title">Cần chú ý <small>tính đến bây giờ</small></h2>
            <div class="ch-att-grid">
                <article v-if="att.appointments" class="app-panel ch-card">
                    <header class="ch-card-head">
                        <h3><i class="pi pi-calendar" aria-hidden="true" /> Lịch hẹn hôm nay</h3>
                        <strong class="ch-count">{{ att.appointments.counts.total }}</strong>
                    </header>
                    <div class="ch-tags">
                        <span class="ch-tag is-warn">Chờ đến {{ att.appointments.counts.booked }}</span>
                        <span class="ch-tag is-ok">Đã đến {{ att.appointments.counts.arrived }}</span>
                        <span v-if="att.appointments.counts.cancelled" class="ch-tag">Đã hủy {{ att.appointments.counts.cancelled }}</span>
                    </div>
                    <ul v-if="att.appointments.upcoming.length" class="ch-list">
                        <li v-for="a in att.appointments.upcoming" :key="a.id">
                            <span class="ch-list-main"><strong>{{ a.time || '--:--' }}</strong> {{ a.customer }}</span>
                            <small>{{ a.services }}</small>
                        </li>
                    </ul>
                    <p v-else class="ch-empty">Không còn khách chờ đến.</p>
                    <Link :href="route('appointments.index')" class="ch-more">Mở lịch hẹn <i class="pi pi-angle-right" aria-hidden="true" /></Link>
                </article>

                <article v-if="att.stock" class="app-panel ch-card">
                    <header class="ch-card-head">
                        <h3><i class="pi pi-box" aria-hidden="true" /> Hàng cần nhập</h3>
                        <strong class="ch-count">{{ att.stock.counts.out + att.stock.counts.low }}</strong>
                    </header>
                    <div class="ch-tags">
                        <span class="ch-tag is-bad">Hết hàng {{ att.stock.counts.out }}</span>
                        <span class="ch-tag is-warn">Sắp hết {{ att.stock.counts.low }}</span>
                    </div>
                    <ul v-if="att.stock.items.length" class="ch-list">
                        <li v-for="p in att.stock.items" :key="p.id">
                            <span class="ch-list-main">{{ p.name }}</span>
                            <small :class="p.status === 'out' ? 'is-bad' : 'is-warn'">còn {{ qty(p.on_hand) }} {{ p.unit }}<template v-if="p.min_stock > 0"> / tối thiểu {{ qty(p.min_stock) }}</template></small>
                        </li>
                    </ul>
                    <p v-else class="ch-empty">Không có hàng sắp hết.</p>
                    <Link :href="route('inventory.index', att.stock.counts.out ? { status: 'out' } : att.stock.counts.low ? { status: 'low' } : {})" class="ch-more">Xem tồn kho <i class="pi pi-angle-right" aria-hidden="true" /></Link>
                </article>

                <article v-if="att.packages" class="app-panel ch-card">
                    <header class="ch-card-head">
                        <h3><i class="pi pi-ticket" aria-hidden="true" /> Gói sắp hết</h3>
                        <strong class="ch-count">{{ att.packages.count }}</strong>
                    </header>
                    <ul v-if="att.packages.items.length" class="ch-list">
                        <li v-for="g in att.packages.items" :key="g.package_id">
                            <Link :href="route('customer_packages.index', { customer: g.customer_id })" class="ch-list-main ch-link">{{ g.customer_name || 'Khách' }} · {{ g.name }}</Link>
                            <small class="is-warn">{{ [daysLeftText(g.days_left), ...g.low_items].filter(Boolean).join(' · ') }}</small>
                        </li>
                    </ul>
                    <p v-else class="ch-empty">Không có gói sắp hết hạn hay sắp hết buổi.</p>
                    <Link :href="route('customer_packages.index')" class="ch-more">Gói của khách <i class="pi pi-angle-right" aria-hidden="true" /></Link>
                </article>

                <article v-if="att.debt" class="app-panel ch-card">
                    <header class="ch-card-head">
                        <h3><i class="pi pi-credit-card" aria-hidden="true" /> Công nợ khách</h3>
                        <strong class="ch-count">{{ money(att.debt.total) }}</strong>
                    </header>
                    <p v-if="att.debt.count" class="ch-note">{{ att.debt.count }} khách đang nợ</p>
                    <ul v-if="att.debt.items.length" class="ch-list">
                        <li v-for="c in att.debt.items" :key="c.id">
                            <Link v-if="can('customers.view')" :href="route('customers.show', c.id)" class="ch-list-main ch-link">{{ c.name }}</Link>
                            <span v-else class="ch-list-main">{{ c.name }}</span>
                            <small><template v-if="c.phone">{{ formatPhone(c.phone) }} · </template><strong class="is-bad">{{ money(c.debt) }}</strong></small>
                        </li>
                    </ul>
                    <p v-else class="ch-empty">Không có khách nợ.</p>
                </article>
            </div>
        </section>

        <!-- ================= Xếp hạng (bản đầy đủ) ================= -->
        <div v-if="full" class="ch-grid" :class="{ 'is-loading': loading }">
            <section class="app-panel ch-card" aria-labelledby="ch-top-p">
                <header class="ch-card-head"><h2 id="ch-top-p">Sản phẩm bán chạy</h2></header>
                <ol v-if="report.top_products.length" class="ch-rank">
                    <li v-for="(i, n) in report.top_products" :key="i.id">
                        <span class="ch-rank-no">{{ n + 1 }}</span>
                        <span class="ch-rank-main">
                            <Link v-if="canSales" :href="salesLink({ item: `product:${i.id}` })" class="ch-link"><strong>{{ i.name }}</strong></Link>
                            <strong v-else>{{ i.name }}</strong>
                            <small>{{ qty(i.qty) }} {{ i.unit }}<template v-if="i.profit !== null"> · lãi {{ money(i.profit) }}</template></small>
                        </span>
                        <strong class="ch-rank-val">{{ money(i.revenue) }}</strong>
                    </li>
                </ol>
                <p v-else class="ch-empty">Chưa bán sản phẩm nào trong kỳ.</p>
            </section>

            <section class="app-panel ch-card" aria-labelledby="ch-top-s">
                <header class="ch-card-head"><h2 id="ch-top-s">Dịch vụ bán chạy</h2></header>
                <ol v-if="report.top_services.length" class="ch-rank">
                    <li v-for="(i, n) in report.top_services" :key="i.id">
                        <span class="ch-rank-no">{{ n + 1 }}</span>
                        <span class="ch-rank-main">
                            <Link v-if="canSales" :href="salesLink({ item: `service:${i.id}` })" class="ch-link"><strong>{{ i.name }}</strong></Link>
                            <strong v-else>{{ i.name }}</strong>
                            <small>{{ qty(i.qty) }} lượt</small>
                        </span>
                        <strong class="ch-rank-val">{{ money(i.revenue) }}</strong>
                    </li>
                </ol>
                <p v-else class="ch-empty">Chưa bán dịch vụ lẻ nào trong kỳ.</p>
            </section>

            <section class="app-panel ch-card" aria-labelledby="ch-top-c">
                <header class="ch-card-head"><h2 id="ch-top-c">Danh mục nổi bật</h2></header>
                <ul v-if="categories.length" class="ch-meters">
                    <li v-for="c in categories" :key="c.kind + c.name">
                        <div class="ch-meter-row"><span>{{ c.name }} <small class="ch-kind">{{ c.kind === 'service' ? 'Dịch vụ' : 'Sản phẩm' }}</small></span><strong>{{ money(c.revenue) }}</strong></div>
                        <div class="ch-meter" aria-hidden="true"><span :class="`is-${c.kind}`" :style="{ width: c.pct + '%' }" /></div>
                    </li>
                </ul>
                <p v-else class="ch-empty">Chưa có dữ liệu.</p>
            </section>

            <section class="app-panel ch-card ch-span2 ch-staff" aria-labelledby="ch-staff">
                <header class="ch-card-head">
                    <h2 id="ch-staff">Nhân viên</h2>
                    <HelpTip label="Cách tính theo nhân viên">Doanh số theo nhân viên của từng dòng hóa đơn (dòng chưa gán thì tính cho người bán)<template v-if="hasPackages">, cộng gói bán trực tiếp</template>; đã trừ hàng trả trong kỳ.<template v-if="hasPackages"> "Buổi làm" là số buổi dịch vụ làm từ gói của khách.</template> Bấm tên nhân viên để xem các mặt hàng người đó đã bán trong kỳ.</HelpTip>
                </header>
                <div v-if="report.staff.length" class="ch-table-wrap">
                    <table class="ch-table">
                        <thead>
                            <tr>
                                <th scope="col">Nhân viên</th>
                                <th scope="col" class="num">Doanh số</th>
                                <th scope="col" class="num">Đơn</th>
                                <th v-if="hasCommission" scope="col" class="num">HH bán</th>
                                <th v-if="hasPackages" scope="col" class="num">Buổi làm</th>
                                <th v-if="hasPackages && hasCommission" scope="col" class="num">HH làm gói</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in report.staff" :key="s.id">
                                <th scope="row">
                                    <Link v-if="canSales && s.id" :href="salesLink({ seller: s.id, tab: 'items' })" class="ch-link">{{ s.name }}</Link>
                                    <template v-else>{{ s.name }}</template>
                                </th>
                                <td class="num"><strong>{{ money(s.revenue) }}</strong></td>
                                <td class="num">{{ qty(s.orders) }}</td>
                                <td v-if="hasCommission" class="num">{{ money(s.commission) }}</td>
                                <td v-if="hasPackages" class="num">{{ qty(s.uses) }}</td>
                                <td v-if="hasPackages && hasCommission" class="num">{{ money(s.use_commission) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="ch-empty">Chưa có doanh số trong kỳ.</p>
            </section>

            <section v-if="cust" class="app-panel ch-card" aria-labelledby="ch-cust">
                <header class="ch-card-head">
                    <h2 id="ch-cust">Khách hàng</h2>
                    <HelpTip label="Cách tính khách hàng">Khách quay lại: khách có tên trên hóa đơn trong kỳ và đã từng mua trước kỳ. Khách lẻ: hóa đơn không chọn khách. Bấm tên khách để xem các hóa đơn của khách trong kỳ.</HelpTip>
                </header>
                <div class="ch-stats">
                    <div><small>Khách mới</small><strong>{{ qty(cust.new) }}</strong></div>
                    <div><small>Khách mua</small><strong>{{ qty(cust.buyers) }}</strong></div>
                    <div><small>Quay lại</small><strong>{{ share(cust.returning, cust.buyers) }}</strong></div>
                    <div><small>Đơn khách lẻ</small><strong>{{ share(cust.walkin_orders, cust.orders) }}</strong></div>
                </div>
                <h3 class="ch-sub-title">Chi tiêu nhiều nhất</h3>
                <ol v-if="cust.top.length" class="ch-rank">
                    <li v-for="(c, n) in cust.top" :key="c.id">
                        <span class="ch-rank-no">{{ n + 1 }}</span>
                        <span class="ch-rank-main">
                            <Link v-if="canSales" :href="salesLink({ customer: c.id })" class="ch-link"><strong>{{ c.name }}</strong></Link>
                            <Link v-else-if="can('customers.view')" :href="route('customers.show', c.id)" class="ch-link"><strong>{{ c.name }}</strong></Link>
                            <strong v-else>{{ c.name }}</strong>
                            <small v-if="c.phone">{{ formatPhone(c.phone) }}</small>
                        </span>
                        <strong class="ch-rank-val">{{ money(c.amount) }}</strong>
                    </li>
                </ol>
                <p v-else class="ch-empty">Chưa có khách mua trong kỳ.</p>
            </section>
        </div>

        <!-- ================= Hóa đơn gần đây ================= -->
        <section v-if="recent" class="app-panel ch-card ch-recent" aria-labelledby="ch-recent">
            <header class="ch-card-head">
                <h2 id="ch-recent">{{ full ? 'Hóa đơn gần đây' : 'Hóa đơn gần đây của bạn' }}</h2>
                <Link :href="route('sales.index')" class="ch-more">Tất cả hóa đơn <i class="pi pi-angle-right" aria-hidden="true" /></Link>
            </header>
            <ul v-if="recent.length" class="ch-invoices">
                <li v-for="s in recent" :key="s.id">
                    <Link :href="route('sales.show', s.id)" class="ch-inv">
                        <span class="ch-inv-main">
                            <strong>{{ s.code }}</strong>
                            <small>{{ timeOf(s.sold_at) }} · {{ s.customer_name || 'Khách lẻ' }}<template v-if="s.methods.length"> · {{ s.methods.join(', ') }}</template></small>
                        </span>
                        <span class="ch-inv-side">
                            <strong>{{ money(s.total) }}</strong>
                            <small v-if="STATUS_TEXT[s.status]" class="is-warn">{{ STATUS_TEXT[s.status] }}</small>
                            <small v-else-if="s.debt_amount > 0" class="is-bad">Nợ {{ money(s.debt_amount) }}</small>
                        </span>
                    </Link>
                </li>
            </ul>
            <p v-else class="ch-empty">Chưa có hóa đơn nào.</p>
        </section>
    </AppLayout>
</template>
