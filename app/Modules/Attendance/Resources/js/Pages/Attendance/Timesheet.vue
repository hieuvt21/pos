<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import AppDialog from '@/Components/AppDialog.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { formatYmd } from '@/utils/date';
import CellInfo from './Partials/CellInfo.vue';
import DayEditDialog from './Partials/DayEditDialog.vue';
import RecordActions from './Partials/RecordActions.vue';
import RecordLine from './Partials/RecordLine.vue';
import RequestItem from './Partials/RequestItem.vue';
import { WEEKDAY_SHORT, addMonth, duration, editText, monthLabel, num, toRec } from './attendance';
import './attendance.css';

/**
 * Bảng công tháng, một trang gồm 3 phần (quyết định #97), từ trên xuống:
 * 1. Tổng hợp (quyết định #105): Nhân viên, Ngày đi làm, Công (nửa công đã cộng 0,5), Công tác, Giờ làm, Vắng, Muộn, Thời gian muộn…,
 *    cuối cùng là Chốt công; ô chỉ ghi số. Cột không ai có số liệu thì server đã bỏ (`data.columns`). Điện thoại: mỗi người một thẻ.
 *    Lọc Tất cả / Đã chốt / Chưa chốt áp dụng cho cả 3 phần. File Excel (TimesheetXlsx) dùng đúng các cột và màu này.
 * 2. Chi tiết theo ngày: lưới giờ vào / ra 1..31, ngày công tác nền xanh dương. Rê chuột (máy tính) hoặc bấm vào ô: giờ, nơi chấm, địa chỉ,
 *    bản đồ, lý do sửa; "Sửa" để quản lý sửa ngay hoặc nhân viên gửi yêu cầu sửa.
 * 3. Diễn giải: app tự ghi công tác ở đâu, yêu cầu sửa, quản lý sửa (server tạo, `row.notes`).
 * Nhân viên không có quyền xem của mọi người chỉ thấy dòng của mình ở cả 3 phần.
 * Chốt công (quyết định #95): quản lý Mở chốt / Chốt lại trong khung chi tiết (bấm tên), "Chốt tất cả" trên thanh công cụ.
 */
const props = defineProps({
    month: { type: String, required: true },
    current: { type: String, required: true },
    data: { type: Object, required: true }, // { days: [{day,date,weekday,future,closed,holiday}], rows: [...], columns: [...], canClose }
    me: { type: Object, required: true }, // { id, mode }
    canBoard: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    requestFrom: { type: String, required: true }, // nhân viên xin sửa được từ ngày này
    shifts: { type: Array, default: () => [] },
    modeLabels: { type: Object, default: () => ({}) },
});

const toast = useToast();
const gridWrap = ref(null);
const todayYmd = (() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();
// Cuộn ngang tới cột hôm nay (điện thoại không phải kéo từ ngày 1)
async function scrollToday() {
    await nextTick();
    const wrap = gridWrap.value;
    const th = wrap?.querySelector('th.is-today');
    if (wrap && th) wrap.scrollLeft = Math.max(0, th.offsetLeft - wrap.clientWidth / 2);
}
onMounted(scrollToday);
const isNarrow = typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;

function goMonth(n) {
    router.get(route('attendance.timesheet'), { month: addMonth(props.month, n) }, { preserveScroll: true, preserveState: true });
}

const pendingTotal = computed(() => props.data.rows.reduce((t, r) => t + (r.summary.pending ?? 0), 0));
/** "Công: 5" hoặc theo giờ "Công: 42,5h". */
const workText = (r) => (r.mode === 'hours' ? `${num(Math.round(r.summary.minutes / 6) / 10)}h` : num(r.summary.workdays));
const absentSet = computed(() => new Map(props.data.rows.map((r) => [r, new Set(r.absent ?? [])])));
const isAbsent = (r, i) => absentSet.value.get(r)?.has(props.data.days[i].day) ?? false;

/* ---------- Tổng hợp ---------- */
const COLS = {
    days: { label: 'Ngày đi làm', text: (x) => x.days },
    workdays: { label: 'Công', text: (x) => num(x.workdays), strong: true },
    away_days: { label: 'Công tác', text: (x) => x.away_days, cls: 'is-trip' },
    minutes: { label: 'Giờ làm', text: (x) => duration(x.minutes) },
    absent: { label: 'Vắng', text: (x) => x.absent, cls: 'is-bad' },
    late_count: { label: 'Muộn', text: (x) => x.late_count, cls: 'is-warn' },
    late_minutes: { label: 'Thời gian muộn', text: (x) => duration(x.late_minutes), cls: 'is-warn' },
    early_count: { label: 'Về sớm', text: (x) => x.early_count, cls: 'is-warn' },
    missing_out: { label: 'Quên chấm ra', text: (x) => x.missing_out, cls: 'is-bad' },
    unknown: { label: 'Chưa rõ vị trí', text: (x) => x.unknown },
    rejected: { label: 'Bị từ chối', text: (x) => x.rejected, cls: 'is-bad' },
};
const cols = computed(() => props.data.columns.map((key) => ({ key, ...COLS[key] })));

/* Lọc theo chốt công (áp dụng cho cả 3 phần). Người không cần chấm công / đã xóa tài khoản: không có trạng thái chốt */
const lockState = (r) => (r.lock?.locked ? 'locked' : r.id && r.tracked ? 'open' : null);
const filter = ref('all');
const FILTERS = [
    { key: 'all', label: 'Tất cả' },
    { key: 'locked', label: 'Đã chốt' },
    { key: 'open', label: 'Chưa chốt' },
];
const countOf = (key) => (key === 'all' ? props.data.rows.length : props.data.rows.filter((r) => lockState(r) === key).length);
const shown = computed(() => (filter.value === 'all' ? props.data.rows : props.data.rows.filter((r) => lockState(r) === filter.value)));
const noted = computed(() => shown.value.filter((r) => r.notes.length));

/** Được sửa ngày này không: quản lý sửa mọi người; nhân viên xin sửa ngày của mình trong khoảng cho phép. Tháng đã chốt: không. */
const canEdit = (r, d) => !!r.id && !d.future && !r.lock?.locked && (props.canManage || (r.id === props.me.id && d.date >= props.requestFrom));
const canTap = (r, i) => !!r.id && !props.data.days[i].future && (!!r.cells[i] || isAbsent(r, i) || canEdit(r, props.data.days[i]));

const cellTitle = (r, d, c, absent) => {
    const bits = [`${r.name}, ${formatYmd(d.date)}`];
    if (c?.in) bits.push(c.out ? `vào ${c.in}, ra ${c.out}` : `chấm ${c.in}`);
    else if (absent) bits.push('vắng');
    if (d.holiday) bits.push(`nghỉ lễ ${d.holiday}`);
    if (c?.half) bits.push('nửa công');
    if (c?.away) bits.push('công tác');
    if (c?.unknown) bits.push('chưa rõ vị trí');
    if (c?.late) bits.push('muộn');
    if (c?.missing_out) bits.push('quên chấm ra');
    if (c?.rejected) bits.push('bị từ chối');
    const lines = [bits.join(', ')];
    for (const e of c?.edits ?? []) lines.push(editText(e));
    if (c?.pending) lines.push(`Chờ duyệt: ${c.pending.check_in}${c.pending.check_out ? ` → ${c.pending.check_out}` : ''} · ${c.pending.reason}`);
    return lines.join('\n');
};

/* ---------- Chốt công ---------- */
const lockBusy = ref(false);
const allOpen = ref(false);
// Người đang cần chấm công chưa chốt (để hiện nút Chốt tất cả)
const unlocked = computed(() => props.data.rows.filter((r) => r.id && r.tracked && !r.lock?.locked).length);
const lockOpts = (done) => ({
    preserveScroll: true,
    preserveState: true,
    onSuccess: done,
    onError: (e) => toast.add({ severity: 'error', summary: e.month ?? Object.values(e)[0] ?? 'Không thực hiện được.', life: 6000 }),
    onFinish: () => (lockBusy.value = false),
});
function lockRow(row, open) {
    if (lockBusy.value) return;
    lockBusy.value = true;
    const params = { user: row.id, month: props.month };
    if (open) router.delete(route('attendance.locks.destroy', params), lockOpts());
    else router.post(route('attendance.locks.store', params), {}, lockOpts());
}
function lockAll() {
    if (lockBusy.value) return;
    lockBusy.value = true;
    router.post(route('attendance.locks.all'), { month: props.month }, lockOpts(() => (allOpen.value = false)));
}

/* ---------- Chi tiết một ô ngày: rê chuột hiện khung nổi, bấm giữ khung; màn chạm mở khung trượt từ dưới ---------- */
const PANEL_W = 352;
const fine = ref(false); // có chuột
const sel = ref(null); // { row, i, day, cell, absent }
const pinned = ref(false);
const pos = ref({});
const panelEl = ref();
let showTimer = null;
let hideTimer = null;
let lastCell = null;
const isSel = (r, i) => sel.value?.row === r && sel.value?.i === i;
const pick = (row, i) => ({ row, i, day: props.data.days[i], cell: row.cells[i], absent: isAbsent(row, i) });
function place(el) {
    const b = el.getBoundingClientRect();
    const left = Math.max(8, Math.min(b.left + b.width / 2 - PANEL_W / 2, window.innerWidth - PANEL_W - 8));
    const above = b.bottom > window.innerHeight * 0.55;
    pos.value = above
        ? { left: `${left}px`, bottom: `${window.innerHeight - b.top + 6}px`, maxHeight: `${b.top - 16}px` }
        : { left: `${left}px`, top: `${b.bottom + 6}px`, maxHeight: `${window.innerHeight - b.bottom - 16}px` };
}
function hoverIn(row, i, ev) {
    if (!fine.value || pinned.value) return;
    clearTimeout(hideTimer);
    clearTimeout(showTimer);
    const el = ev.currentTarget;
    showTimer = setTimeout(
        () => {
            place(el);
            sel.value = pick(row, i);
        },
        sel.value ? 0 : 150,
    );
}
function hoverOut() {
    clearTimeout(showTimer);
    if (fine.value && !pinned.value) hideTimer = setTimeout(closeCell, 180);
}
const panelIn = () => clearTimeout(hideTimer);
function tap(row, i, ev) {
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
    if (pinned.value && isSel(row, i)) return closeCell(); // bấm lại ô đang mở: đóng
    lastCell = ev.currentTarget;
    if (fine.value) place(lastCell);
    sel.value = pick(row, i);
    pinned.value = true;
    if (fine.value && ev.detail === 0) nextTick(() => panelEl.value?.focus()); // mở bằng bàn phím
}
function closeCell(returnFocus = false) {
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
    sel.value = null;
    pinned.value = false;
    if (returnFocus === true) lastCell?.focus();
}
const onDocDown = (e) => {
    if (fine.value && pinned.value && !panelEl.value?.contains(e.target) && !e.target.closest?.('.cc-cell')) closeCell();
};
const onKey = (e) => e.key === 'Escape' && fine.value && sel.value && closeCell(true);
const onScroll = (e) => fine.value && sel.value && !panelEl.value?.contains(e.target) && closeCell(); // khung nổi không cuộn theo ô
let mq = null;
const onMq = () => {
    fine.value = mq.matches;
    closeCell();
};
onMounted(() => {
    mq = window.matchMedia('(hover: hover) and (pointer: fine)');
    fine.value = mq.matches;
    mq.addEventListener('change', onMq);
    document.addEventListener('pointerdown', onDocDown);
    document.addEventListener('keydown', onKey);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', closeCell);
});
onBeforeUnmount(() => {
    mq?.removeEventListener('change', onMq);
    document.removeEventListener('pointerdown', onDocDown);
    document.removeEventListener('keydown', onKey);
    window.removeEventListener('scroll', onScroll, true);
    window.removeEventListener('resize', closeCell);
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
});
const selEditLabel = computed(() => {
    const x = sel.value;
    if (!x || !canEdit(x.row, x.day)) return '';
    if (props.canManage) return x.cell?.recs?.length ? 'Sửa' : 'Thêm công';
    return x.cell?.pending ? 'Gửi lại yêu cầu' : 'Sửa';
});
function detailFromCell() {
    const x = sel.value;
    closeCell();
    if (x) openDetail(x.row, x.day.date);
}
function editFromCell() {
    const x = sel.value;
    closeCell();
    if (x) openEdit(x.row, x.day.date, x.cell?.recs ?? []);
}

/* ---------- Sửa công một ngày ---------- */
const edit = ref({ open: false, date: '', userId: null, userName: '', mode: 'daily', records: [] });
function openEdit(row, date, records) {
    edit.value = { open: true, date, userId: row.id, userName: row.name, mode: row.mode, records };
}

/* ---------- Khung chi tiết một nhân viên ---------- */
const detail = ref(null); // { row, focus, records, requests, loading }
async function openDetail(row, focusDate = null) {
    if (!row.id) return;
    detail.value = { row, focus: focusDate, records: [], requests: [], loading: true };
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
        const json = res.ok ? await res.json() : {};
        d.records = json.records ?? [];
        d.requests = json.requests ?? [];
    } finally {
        d.loading = false;
        if (d.focus) setTimeout(() => document.getElementById(`ts-day-${d.focus}`)?.scrollIntoView({ block: 'start', behavior: 'smooth' }), 50);
    }
}
// Sau khi sửa / duyệt (trang tải lại số liệu): cập nhật dòng đang mở, nạp lại chi tiết, đóng khung nhỏ
watch(
    () => props.data,
    () => {
        closeCell();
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
const detailOwn = computed(() => detail.value?.row.id === props.me.id);
const weekdayOf = (ymd) => WEEKDAY_SHORT[((new Date(`${ymd}T00:00`).getDay() + 6) % 7) + 1];
const dayInfo = (ymd) => props.data.days.find((d) => d.date === ymd);
</script>

<template>
    <Head title="Bảng công" />
    <AppLayout title="Bảng công">
        <div class="cc-page">
            <section class="app-panel" aria-labelledby="ts-sum">
                <div class="app-toolbar cc-toolbar">
                    <div class="cc-datenav">
                        <Button icon="pi pi-chevron-left" text rounded aria-label="Tháng trước" @click="goMonth(-1)" />
                        <strong class="cc-datenav-label">{{ monthLabel(month) }}</strong>
                        <Button icon="pi pi-chevron-right" text rounded aria-label="Tháng sau" :disabled="month >= current" @click="goMonth(1)" />
                    </div>
                    <div v-if="data.rows.length > 1" class="app-chips" role="group" aria-label="Lọc theo chốt công">
                        <button
                            v-for="f in FILTERS"
                            :key="f.key"
                            type="button"
                            class="app-chip"
                            :class="{ 'is-on': filter === f.key }"
                            :aria-pressed="filter === f.key"
                            @click="filter = f.key"
                        >
                            {{ f.label }} <span class="cc-chip-n">{{ countOf(f.key) }}</span>
                        </button>
                    </div>
                    <div class="cc-toolbar-end">
                        <Link v-if="canManage && pendingTotal" :href="`${route('attendance.index')}#yeu-cau`" class="cc-link cc-link-warn">
                            <i class="pi pi-inbox" aria-hidden="true" /> Chờ duyệt ({{ pendingTotal }})
                        </Link>
                        <Link v-if="canBoard" :href="`${route('attendance.index')}#theo-ngay`" class="cc-link"><i class="pi pi-users" aria-hidden="true" /> Hôm nay</Link>
                        <Link v-else :href="route('attendance.index')" class="cc-link"><i class="pi pi-map-marker" aria-hidden="true" /> Chấm công</Link>
                        <Button v-if="canManage && data.canClose && unlocked" label="Chốt tất cả" icon="pi pi-lock" outlined @click="allOpen = true" />
                        <a v-if="canBoard" :href="route('attendance.timesheet.export', { month })" class="p-button p-component p-button-outlined cc-export">
                            <i class="pi pi-file-excel" aria-hidden="true" /> <span>Xuất Excel</span>
                        </a>
                    </div>
                </div>

                <p v-if="!data.rows.length" class="cc-empty">Chưa có nhân viên nào chấm công.</p>
                <p v-else-if="!shown.length" class="cc-empty">{{ filter === 'locked' ? 'Chưa có ai chốt công tháng này.' : 'Mọi người đã chốt công tháng này.' }}</p>

                <!-- 1. Tổng hợp -->
                <template v-else>
                    <h2 id="ts-sum" class="cc-h cc-ts-h"><i class="pi pi-chart-bar" aria-hidden="true" /> Tổng hợp</h2>
                    <div class="cc-tablewrap">
                        <table class="cc-table cc-sum">
                            <thead>
                                <tr>
                                    <th scope="col" class="cc-sticky">Nhân viên</th>
                                    <th v-for="c in cols" :key="c.key" scope="col">{{ c.label }}</th>
                                    <th scope="col">Chốt công</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in shown" :key="r.id ?? r.name">
                                    <th scope="row" class="cc-sticky">
                                        <button type="button" class="cc-namebtn" :disabled="!r.id" @click="openDetail(r)">
                                            <UserAvatar :name="r.name" :url="r.avatar_url" />
                                            <span>
                                                <strong>{{ r.name }}</strong>
                                                <small>{{ modeLabels[r.mode] }}</small>
                                            </span>
                                        </button>
                                    </th>
                                    <td
                                        v-for="c in cols"
                                        :key="c.key"
                                        :data-label="c.label"
                                        :class="[r.summary[c.key] ? c.cls : 'is-zero', { 'is-main': c.strong }]"
                                    >
                                        {{ r.summary[c.key] ? c.text(r.summary) : '–' }}
                                    </td>
                                    <td class="cc-sum-lock">
                                        <span v-if="lockState(r) === 'locked'" class="cc-lockbadge is-locked" :title="r.lock.text">
                                            <i class="pi pi-lock" aria-hidden="true" /> Đã chốt<span class="cc-sr">. {{ r.lock.text }}</span>
                                        </span>
                                        <span v-else-if="lockState(r) === 'open'" class="cc-lockbadge" :title="r.lock?.text">
                                            <i class="pi pi-lock-open" aria-hidden="true" /> Chưa chốt
                                        </span>
                                        <template v-else>–</template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </section>

            <!-- 2. Chi tiết theo ngày -->
            <section v-if="shown.length" class="app-panel" aria-labelledby="ts-grid">
                <h2 id="ts-grid" class="cc-h cc-ts-h"><i class="pi pi-calendar" aria-hidden="true" /> Chi tiết theo ngày</h2>
                <p class="cc-muted cc-grid-hint">
                    {{ fine ? 'Rê chuột vào một ngày để xem giờ và nơi chấm; bấm để giữ khung' : 'Chạm vào một ngày để xem giờ và nơi chấm' }}{{ canManage ? ', sửa giờ hoặc thêm công.' : ' hoặc xin sửa giờ.' }}
                </p>
                <div ref="gridWrap" class="cc-tablewrap">
                    <table class="cc-table cc-grid">
                        <thead>
                            <tr>
                                <th scope="col" class="cc-sticky">Nhân viên</th>
                                <th
                                    v-for="d in data.days"
                                    :key="d.day"
                                    scope="col"
                                    :class="{ 'is-sun': d.weekday === 7, 'is-closed': d.closed, 'is-today': d.date === todayYmd, 'is-future': d.future }"
                                    :title="d.holiday ?? undefined"
                                >
                                    <span>{{ d.day }}</span><small>{{ d.holiday ? 'Lễ' : WEEKDAY_SHORT[d.weekday] }}</small>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in shown" :key="r.id ?? r.name">
                                <th scope="row" class="cc-sticky">
                                    <button type="button" class="cc-namebtn is-compact" :disabled="!r.id" @click="openDetail(r)">
                                        <span>
                                            <strong>
                                                <i v-if="r.lock?.locked" class="pi pi-lock cc-name-lock" role="img" :aria-label="r.lock.text" :title="r.lock.text" />
                                                {{ r.name }}
                                            </strong>
                                            <small class="cc-namestats">Công: {{ workText(r) }}, Vắng: {{ r.summary.absent }}, Muộn: {{ r.summary.late_count }}</small>
                                        </span>
                                    </button>
                                </th>
                                <td
                                    v-for="(c, i) in r.cells"
                                    :key="i"
                                    :class="{
                                        'is-sun': data.days[i].weekday === 7,
                                        'is-closed': data.days[i].closed,
                                        'is-away': c?.away,
                                        'is-unknown': c?.unknown && !c?.away,
                                        'is-late': c?.late,
                                        'is-missing': c?.missing_out,
                                        'is-rejected': c?.rejected,
                                        'is-absent': !c?.count && isAbsent(r, i),
                                        'is-future': data.days[i].future,
                                        'is-today': data.days[i].date === todayYmd,
                                    }"
                                >
                                    <button
                                        v-if="canTap(r, i)"
                                        type="button"
                                        class="cc-cell"
                                        :class="{ 'is-empty': !c?.in && !isAbsent(r, i), 'is-pending': c?.pending, 'is-sel': isSel(r, i) }"
                                        :aria-label="cellTitle(r, data.days[i], c, isAbsent(r, i))"
                                        aria-haspopup="dialog"
                                        @mouseenter="hoverIn(r, i, $event)"
                                        @mouseleave="hoverOut"
                                        @click="tap(r, i, $event)"
                                    >
                                        <template v-if="c?.in">
                                            <span class="cc-cell-in">{{ c.in }}</span>
                                            <small v-if="c.out" class="cc-cell-sub">{{ c.out }}</small>
                                            <small v-else-if="c.half" class="cc-cell-sub">½ công</small>
                                            <small v-else-if="c.count > 1" class="cc-cell-sub">{{ c.count }} lượt</small>
                                        </template>
                                        <span v-else-if="isAbsent(r, i)" class="cc-cell-absent">Vắng</span>
                                        <span v-if="c?.edits?.length" class="cc-dot" aria-hidden="true" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul class="cc-legend" aria-label="Chú thích">
                    <li><span class="cc-sw">8:05</span> Giờ vào (giờ ra ở dòng dưới)</li>
                    <li><span class="cc-sw is-away" /> Công tác</li>
                    <li><span class="cc-sw is-late" /> Muộn</li>
                    <li><span class="cc-sw is-absent">V</span> Vắng</li>
                    <li><span class="cc-sw is-edited" /> Đã sửa / thêm công</li>
                    <li><span class="cc-sw is-pending" /> Đang chờ duyệt</li>
                    <li><span class="cc-sw is-unknown" /> Chưa rõ vị trí</li>
                    <li><span class="cc-sw is-missing" /> Quên chấm ra</li>
                    <li><span class="cc-sw is-rejected">×</span> Bị từ chối</li>
                    <li><span class="cc-sw is-closed" /> Cửa hàng nghỉ (không tính vắng)</li>
                </ul>
            </section>

            <!-- 3. Diễn giải tự động -->
            <section v-if="shown.length" class="app-panel cc-notes" aria-labelledby="ts-notes">
                <h2 id="ts-notes" class="cc-h cc-ts-h"><i class="pi pi-align-left" aria-hidden="true" /> Diễn giải</h2>
                <p v-if="!noted.length" class="cc-empty">Tháng này chưa có công tác, yêu cầu sửa hay chỉnh sửa nào.</p>
                <ul v-else class="cc-notes-grid">
                    <li v-for="r in noted" :key="r.id ?? r.name" class="cc-note-card">
                        <h3>{{ r.name }}</h3>
                        <ul>
                            <li v-for="(n, k) in r.notes" :key="k" :class="[`is-${n.kind}`, n.status && `is-${n.status}`]">
                                <strong>{{ n.days }}:</strong> {{ n.text }}
                            </li>
                        </ul>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Chi tiết ô ngày: máy tính khung nổi cạnh ô, màn chạm khung trượt từ dưới lên -->
        <Teleport to="body">
            <div
                v-if="fine && sel"
                ref="panelEl"
                class="cc-cellpanel"
                :class="{ 'is-pinned': pinned }"
                :style="pos"
                role="dialog"
                :aria-label="`${sel.row.name}, ${formatYmd(sel.day.date)}`"
                tabindex="-1"
                @mouseenter="panelIn"
                @mouseleave="hoverOut"
            >
                <Button v-if="pinned" class="cc-cal-close" icon="pi pi-times" text rounded size="small" severity="secondary" aria-label="Đóng" @click="closeCell(true)" />
                <CellInfo :sel="sel" :canManage="canManage" :editLabel="selEditLabel" @detail="detailFromCell" @edit="editFromCell" />
            </div>
        </Teleport>
        <Drawer
            :visible="!fine && !!sel"
            position="bottom"
            class="cc-cellsheet"
            header="Chi tiết ngày"
            :style="{ height: 'auto', maxHeight: '85vh' }"
            @update:visible="(v) => !v && closeCell()"
        >
            <CellInfo v-if="sel" :sel="sel" :canManage="canManage" :editLabel="selEditLabel" @detail="detailFromCell" @edit="editFromCell" />
        </Drawer>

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
                    <div><dt>Vắng</dt><dd :class="{ 'is-bad': detail.row.summary.absent }">{{ detail.row.summary.absent }}</dd></div>
                    <div><dt>Muộn</dt><dd>{{ detail.row.summary.late_count }}</dd></div>
                    <div v-if="detail.row.summary.late_minutes"><dt>Thời gian muộn</dt><dd>{{ duration(detail.row.summary.late_minutes) }}</dd></div>
                </dl>

                <div v-if="detail.row.lock?.locked || (canManage && detail.row.tracked && data.canClose)" class="cc-lockbar" :class="{ 'is-locked': detail.row.lock?.locked }">
                    <p>
                        <i class="pi" :class="detail.row.lock?.locked ? 'pi-lock' : 'pi-lock-open'" aria-hidden="true" />
                        {{ detail.row.lock ? detail.row.lock.text : 'Chưa chốt công tháng này' }}
                    </p>
                    <template v-if="canManage">
                        <Button
                            v-if="detail.row.lock?.locked"
                            label="Mở chốt"
                            icon="pi pi-lock-open"
                            size="small"
                            outlined
                            :loading="lockBusy"
                            @click="lockRow(detail.row, true)"
                        />
                        <Button
                            v-else-if="data.canClose"
                            :label="detail.row.lock ? 'Chốt lại' : 'Chốt công'"
                            icon="pi pi-lock"
                            size="small"
                            :loading="lockBusy"
                            @click="lockRow(detail.row, false)"
                        />
                    </template>
                </div>

                <section v-if="detail.requests.length" class="cc-reqs" aria-labelledby="ts-reqs">
                    <h3 id="ts-reqs" class="cc-h"><i class="pi pi-inbox" aria-hidden="true" /> Yêu cầu sửa trong tháng</h3>
                    <RequestItem v-for="q in detail.requests" :key="q.id" :request="q" :canManage="canManage" :own="detailOwn" />
                </section>

                <p v-if="detail.loading && !detail.records.length" class="cc-muted"><i class="pi pi-spin pi-spinner" aria-hidden="true" /> Đang tải…</p>
                <p v-else-if="!detail.records.length" class="cc-empty">Không có lượt chấm công nào.</p>
                <div v-for="d in detailDays" :id="`ts-day-${d.date}`" :key="d.date" class="cc-dday" :class="{ 'is-focus': d.date === detail.focus }">
                    <p class="cc-day">
                        <strong>{{ weekdayOf(d.date) }}</strong> {{ formatYmd(d.date) }}
                        <Button
                            v-if="dayInfo(d.date) && canEdit(detail.row, dayInfo(d.date))"
                            :label="canManage ? 'Sửa' : 'Xin sửa'"
                            icon="pi pi-pencil"
                            size="small"
                            text
                            class="cc-day-edit"
                            @click="openEdit(detail.row, d.date, d.records.map(toRec))"
                        />
                    </p>
                    <RecordLine v-for="rec in d.records" :key="rec.id" :record="rec" :showHistory="canManage || detailOwn">
                        <template v-if="canManage && !detail.row.lock?.locked" #actions><RecordActions :record="rec" :shifts="shifts" quick /></template>
                    </RecordLine>
                </div>
            </template>
        </Drawer>

        <AppDialog v-model:visible="allOpen" :header="`Chốt công ${monthLabel(month).toLowerCase()}`" :style="{ width: '26rem' }">
            <p class="cc-lock-text">
                Chốt cho {{ unlocked }} người đang cần chấm công chưa chốt. Người còn yêu cầu sửa chờ duyệt sẽ được bỏ qua.
                Sau khi chốt, nhân viên không xin sửa được nữa; muốn sửa thì Mở chốt từng người.
            </p>
            <template #footer>
                <div class="dialog-actions">
                    <Button label="Hủy" severity="secondary" text @click="allOpen = false" />
                    <Button label="Chốt tất cả" icon="pi pi-lock" :loading="lockBusy" @click="lockAll" />
                </div>
            </template>
        </AppDialog>

        <DayEditDialog
            v-model:visible="edit.open"
            :date="edit.date"
            :userId="edit.userId"
            :userName="edit.userName"
            :mode="edit.mode"
            :records="edit.records"
            :shifts="shifts"
            :asManager="canManage"
        />
    </AppLayout>
</template>
