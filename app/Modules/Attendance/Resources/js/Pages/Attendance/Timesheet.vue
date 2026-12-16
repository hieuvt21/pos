<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import AppLayout from '@/Layouts/AppLayout.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { formatYmd } from '@/utils/date';
import RecordActions from './Partials/RecordActions.vue';
import RecordLine from './Partials/RecordLine.vue';
import { WEEKDAY_SHORT, addMonth, duration, monthLabel, num } from './attendance';
import './attendance.css';

/**
 * Bảng công tháng: tab Tổng hợp (mỗi nhân viên một dòng) và tab Theo ngày (lưới 1..31).
 * Bấm một nhân viên (hoặc một ô) mở khung chi tiết các lượt trong tháng; quản lý sửa được ngay ở đó.
 */
const props = defineProps({
    month: { type: String, required: true },
    current: { type: String, required: true },
    data: { type: Object, required: true }, // { days: [{day,date,weekday,future}], rows: [...] }
    canManage: { type: Boolean, default: false },
    shifts: { type: Array, default: () => [] },
    modeLabels: { type: Object, default: () => ({}) },
});

const tab = ref('summary');
const gridWrap = ref(null);
const todayYmd = (() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();
// Mở tab Theo ngày: cuộn ngang tới cột hôm nay (điện thoại không phải kéo từ ngày 1)
watch(tab, async (t) => {
    if (t !== 'grid') return;
    await nextTick();
    const wrap = gridWrap.value;
    const th = wrap?.querySelector('th.is-today');
    if (wrap && th) wrap.scrollLeft = Math.max(0, th.offsetLeft - wrap.clientWidth / 2);
});
const isNarrow = typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;

function goMonth(n) {
    router.get(route('attendance.timesheet'), { month: addMonth(props.month, n) }, { preserveScroll: true, preserveState: true });
}

const totals = computed(() =>
    props.data.rows.reduce(
        (t, r) => ({
            workdays: t.workdays + r.summary.workdays,
            minutes: t.minutes + r.summary.minutes,
            late: t.late + r.summary.late_count,
            away: t.away + r.summary.away_days,
        }),
        { workdays: 0, minutes: 0, late: 0, away: 0 },
    ),
);

const cellText = (c) => (c == null ? '' : c.rejected ? '×' : c.unit === 'h' ? `${num(c.value)}h` : num(c.value));
const cellTitle = (r, d, c) => {
    if (!c) return '';
    const bits = [`${r.name}, ${formatYmd(d.date)}: ${cellText(c)}`];
    if (c.away) bits.push('công tác');
    if (c.unknown) bits.push('chưa rõ vị trí');
    if (c.late) bits.push('đi trễ');
    if (c.missing_out) bits.push('quên chấm ra');
    if (c.open) bits.push('đang trong ca');
    if (c.rejected) bits.push('bị từ chối');
    return bits.join(', ');
};

/* ---------- Khung chi tiết một nhân viên ---------- */
const detail = ref(null); // { row, focus, records, loading }
async function openDetail(row, focusDate = null) {
    if (!row.id) return;
    detail.value = { row, focus: focusDate, records: [], loading: true };
    await loadDetail();
}
async function loadDetail() {
    if (!detail.value) return;
    const d = detail.value;
    d.loading = true;
    try {
        const res = await fetch(route('attendance.timesheet.user', { user: d.row.id, month: props.month }), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        d.records = res.ok ? (await res.json()).records : [];
    } finally {
        d.loading = false;
        if (d.focus) setTimeout(() => document.getElementById(`ts-day-${d.focus}`)?.scrollIntoView({ block: 'start', behavior: 'smooth' }), 50);
    }
}
// Sau khi quản lý sửa (trang tải lại số liệu), cập nhật dòng đang mở và nạp lại chi tiết
watch(
    () => props.data,
    () => {
        if (!detail.value) return;
        detail.value.row = props.data.rows.find((r) => r.id === detail.value.row.id) ?? detail.value.row;
        loadDetail();
    },
);
const detailDays = computed(() => {
    const map = new Map();
    for (const r of detail.value?.records ?? []) {
        if (!map.has(r.date)) map.set(r.date, []);
        map.get(r.date).push(r);
    }
    return [...map.entries()].map(([date, records]) => ({ date, records }));
});
</script>

<template>
    <Head title="Bảng công" />
    <AppLayout title="Bảng công">
        <div class="cc-page cc-wide">
            <section class="app-panel app-fill">
                <div class="app-toolbar cc-toolbar">
                    <div class="cc-datenav">
                        <Button icon="pi pi-chevron-left" text rounded aria-label="Tháng trước" @click="goMonth(-1)" />
                        <strong class="cc-datenav-label">{{ monthLabel(month) }}</strong>
                        <Button icon="pi pi-chevron-right" text rounded aria-label="Tháng sau" :disabled="month >= current" @click="goMonth(1)" />
                    </div>
                    <div class="app-chips" role="tablist" aria-label="Cách xem">
                        <button type="button" role="tab" class="app-chip" :class="{ 'is-on': tab === 'summary' }" :aria-selected="tab === 'summary'" @click="tab = 'summary'">Tổng hợp</button>
                        <button type="button" role="tab" class="app-chip" :class="{ 'is-on': tab === 'grid' }" :aria-selected="tab === 'grid'" @click="tab = 'grid'">Theo ngày</button>
                    </div>
                    <div class="cc-toolbar-end">
                        <Link :href="route('attendance.board')" class="cc-link"><i class="pi pi-users" aria-hidden="true" /> Hôm nay</Link>
                        <a :href="route('attendance.timesheet.export', { month })" class="p-button p-component p-button-outlined cc-export">
                            <i class="pi pi-file-excel" aria-hidden="true" /> <span>Xuất Excel</span>
                        </a>
                    </div>
                </div>

                <dl class="cc-stats cc-stats-month">
                    <div><dt>Nhân viên</dt><dd>{{ data.rows.length }}</dd></div>
                    <div v-if="totals.workdays"><dt>Tổng công</dt><dd>{{ num(totals.workdays) }}</dd></div>
                    <div v-if="totals.minutes"><dt>Tổng giờ làm</dt><dd>{{ num(Math.round(totals.minutes / 6) / 10) }} giờ</dd></div>
                    <div><dt>Lượt đi trễ</dt><dd>{{ totals.late }}</dd></div>
                    <div><dt>Ngày công tác</dt><dd>{{ totals.away }}</dd></div>
                </dl>

                <p v-if="!data.rows.length" class="cc-empty">Chưa có nhân viên nào chấm công.</p>

                <!-- Tổng hợp -->
                <div v-else-if="tab === 'summary'" class="cc-tablewrap">
                    <table class="cc-table">
                        <thead>
                            <tr>
                                <th scope="col" class="cc-sticky">Nhân viên</th>
                                <th scope="col">Ngày đi làm</th>
                                <th scope="col">Công</th>
                                <th scope="col">Giờ làm</th>
                                <th scope="col">Công tác</th>
                                <th scope="col">Chưa rõ vị trí</th>
                                <th scope="col">Đi trễ</th>
                                <th scope="col">Về sớm</th>
                                <th scope="col">Quên chấm ra</th>
                                <th scope="col">Bị từ chối</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in data.rows" :key="r.id ?? r.name">
                                <th scope="row" class="cc-sticky">
                                    <button type="button" class="cc-namebtn" :disabled="!r.id" @click="openDetail(r)">
                                        <UserAvatar :name="r.name" :url="r.avatar_url" />
                                        <span><strong>{{ r.name }}</strong><small>{{ modeLabels[r.mode] }}</small></span>
                                    </button>
                                </th>
                                <td>{{ r.summary.days }}</td>
                                <td>{{ r.summary.workdays ? num(r.summary.workdays) : '–' }}</td>
                                <td>{{ r.summary.minutes ? duration(r.summary.minutes) : '–' }}</td>
                                <td>{{ r.summary.away_days ? `${r.summary.away_days} ngày` : '–' }}</td>
                                <td>{{ r.summary.unknown || '–' }}</td>
                                <td :class="{ 'is-warn': r.summary.late_count }">{{ r.summary.late_count ? `${r.summary.late_count} lần · ${duration(r.summary.late_minutes)}` : '–' }}</td>
                                <td :class="{ 'is-warn': r.summary.early_count }">{{ r.summary.early_count || '–' }}</td>
                                <td :class="{ 'is-bad': r.summary.missing_out }">{{ r.summary.missing_out || '–' }}</td>
                                <td :class="{ 'is-bad': r.summary.rejected }">{{ r.summary.rejected || '–' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Theo ngày -->
                <template v-else>
                    <div ref="gridWrap" class="cc-tablewrap">
                        <table class="cc-table cc-grid">
                            <thead>
                                <tr>
                                    <th scope="col" class="cc-sticky">Nhân viên</th>
                                    <th v-for="d in data.days" :key="d.day" scope="col" :class="{ 'is-sun': d.weekday === 7, 'is-today': d.date === todayYmd, 'is-future': d.future }">
                                        <span>{{ d.day }}</span><small>{{ WEEKDAY_SHORT[d.weekday] }}</small>
                                    </th>
                                    <th scope="col">Công / giờ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in data.rows" :key="r.id ?? r.name">
                                    <th scope="row" class="cc-sticky">
                                        <button type="button" class="cc-namebtn is-compact" :disabled="!r.id" @click="openDetail(r)">{{ r.name }}</button>
                                    </th>
                                    <td
                                        v-for="(c, i) in r.cells"
                                        :key="i"
                                        :class="{
                                            'is-sun': data.days[i].weekday === 7,
                                            'is-away': c?.away,
                                            'is-unknown': c?.unknown,
                                            'is-late': c?.late,
                                            'is-missing': c?.missing_out,
                                            'is-rejected': c?.rejected,
                                            'is-future': data.days[i].future,
                                            'is-today': data.days[i].date === todayYmd,
                                        }"
                                    >
                                        <button v-if="c" type="button" class="cc-cell" :title="cellTitle(r, data.days[i], c)" :aria-label="cellTitle(r, data.days[i], c)" @click="openDetail(r, data.days[i].date)">
                                            {{ cellText(c) }}
                                        </button>
                                    </td>
                                    <td class="cc-grid-total">
                                        {{ r.summary.workdays ? num(r.summary.workdays) : '' }}{{ r.summary.workdays && r.summary.minutes ? ' · ' : '' }}{{ r.summary.minutes ? `${num(Math.round(r.summary.minutes / 6) / 10)}h` : '' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <ul class="cc-legend" aria-label="Chú thích">
                        <li><span class="cc-sw is-away" /> Công tác</li>
                        <li><span class="cc-sw is-unknown" /> Chưa rõ vị trí</li>
                        <li><span class="cc-sw is-late" /> Đi trễ</li>
                        <li><span class="cc-sw is-missing" /> Quên chấm ra</li>
                        <li><span class="cc-sw is-rejected">×</span> Bị từ chối</li>
                        <li>Số = công (1, 0,5); “h” = giờ làm</li>
                    </ul>
                </template>
            </section>
        </div>

        <Drawer
            :visible="!!detail"
            :position="isNarrow ? 'bottom' : 'right'"
            :header="detail ? `${detail.row.name} · ${monthLabel(month)}` : ''"
            class="cc-drawer"
            :style="isNarrow ? { height: '88vh' } : { width: '34rem' }"
            @update:visible="(v) => !v && (detail = null)"
        >
            <template v-if="detail">
                <dl class="cc-stats">
                    <div><dt>Ngày đi làm</dt><dd>{{ detail.row.summary.days }}</dd></div>
                    <div v-if="detail.row.summary.workdays"><dt>Công</dt><dd>{{ num(detail.row.summary.workdays) }}</dd></div>
                    <div v-if="detail.row.summary.minutes"><dt>Giờ làm</dt><dd>{{ duration(detail.row.summary.minutes) }}</dd></div>
                    <div><dt>Đi trễ</dt><dd>{{ detail.row.summary.late_count }} lần</dd></div>
                </dl>
                <p v-if="detail.loading && !detail.records.length" class="cc-muted"><i class="pi pi-spin pi-spinner" aria-hidden="true" /> Đang tải…</p>
                <p v-else-if="!detail.records.length" class="cc-empty">Không có lượt chấm công nào.</p>
                <div v-for="d in detailDays" :id="`ts-day-${d.date}`" :key="d.date" class="cc-dday" :class="{ 'is-focus': d.date === detail.focus }">
                    <p class="cc-day">
                        <strong>{{ WEEKDAY_SHORT[((new Date(d.date + 'T00:00').getDay() + 6) % 7) + 1] }}</strong> {{ formatYmd(d.date) }}
                    </p>
                    <RecordLine v-for="rec in d.records" :key="rec.id" :record="rec" :showHistory="canManage">
                        <template v-if="canManage" #actions><RecordActions :record="rec" :shifts="shifts" quick /></template>
                    </RecordLine>
                </div>
            </template>
        </Drawer>
    </AppLayout>
</template>
