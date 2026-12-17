<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import Popover from 'primevue/popover';
import AppDialog from '@/Components/AppDialog.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { formatYmd } from '@/utils/date';
import DayEditDialog from './Partials/DayEditDialog.vue';
import RecordActions from './Partials/RecordActions.vue';
import RecordLine from './Partials/RecordLine.vue';
import RequestItem from './Partials/RequestItem.vue';
import { WEEKDAY_SHORT, addMonth, duration, editText, monthLabel, num, toRec } from './attendance';
import './attendance.css';

/**
 * Bảng công tháng: tab Theo ngày (lưới giờ chấm công 1..31, mặc định) và tab Tổng hợp.
 * Bấm một ngày: xem giờ, lý do sửa (chấm vàng), yêu cầu đang chờ; bấm "Sửa" để quản lý sửa ngay
 * hoặc nhân viên gửi yêu cầu sửa. Nhân viên không có quyền xem của mọi người chỉ thấy dòng của mình.
 * Chốt công (quyết định #95): ổ khóa cạnh tên người đã chốt; quản lý Mở chốt / Chốt lại trong khung chi tiết, "Chốt tất cả" trên thanh công cụ.
 */
const props = defineProps({
    month: { type: String, required: true },
    current: { type: String, required: true },
    data: { type: Object, required: true }, // { days: [{day,date,weekday,future,closed,holiday}], rows: [...] }
    me: { type: Object, required: true }, // { id, mode }
    canBoard: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    requestFrom: { type: String, required: true }, // nhân viên xin sửa được từ ngày này
    shifts: { type: Array, default: () => [] },
    modeLabels: { type: Object, default: () => ({}) },
});

const toast = useToast();
const tab = ref('grid');
const gridWrap = ref(null);
const todayYmd = (() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();
// Cuộn ngang tới cột hôm nay (điện thoại không phải kéo từ ngày 1)
async function scrollToday() {
    if (tab.value !== 'grid') return;
    await nextTick();
    const wrap = gridWrap.value;
    const th = wrap?.querySelector('th.is-today');
    if (wrap && th) wrap.scrollLeft = Math.max(0, th.offsetLeft - wrap.clientWidth / 2);
}
onMounted(scrollToday);
watch(tab, scrollToday);
const isNarrow = typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;

function goMonth(n) {
    router.get(route('attendance.timesheet'), { month: addMonth(props.month, n) }, { preserveScroll: true, preserveState: true });
}

const pendingTotal = computed(() => props.data.rows.reduce((t, r) => t + (r.summary.pending ?? 0), 0));
/** "Công: 5" hoặc theo giờ "Công: 42,5h". */
const workText = (r) => (r.mode === 'hours' ? `${num(Math.round(r.summary.minutes / 6) / 10)}h` : num(r.summary.workdays));
const absentSet = computed(() => new Map(props.data.rows.map((r) => [r, new Set(r.absent ?? [])])));
const isAbsent = (r, i) => absentSet.value.get(r)?.has(props.data.days[i].day) ?? false;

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
    if (c?.late) bits.push('đi trễ');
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

/* ---------- Bấm một ngày: khung nhỏ ---------- */
const pop = ref();
const popOpen = ref(false);
const sel = ref(null); // { row, i, day, cell, absent }
function openCell(ev, row, i) {
    const target = ev.currentTarget;
    const same = popOpen.value && sel.value?.row === row && sel.value?.i === i;
    pop.value?.hide();
    if (same) return; // bấm lại ô đang mở: đóng
    sel.value = { row, i, day: props.data.days[i], cell: row.cells[i], absent: isAbsent(row, i) };
    setTimeout(() => pop.value?.show(ev, target), 0);
}
const selTags = computed(() => {
    const c = sel.value?.cell;
    if (!c) return [];
    return [
        c.late && 'Đi trễ',
        c.half && 'Nửa công',
        c.away && 'Công tác',
        c.unknown && 'Chưa rõ vị trí',
        c.missing_out && 'Quên chấm ra',
        c.open && 'Đang trong ca',
        c.rejected && 'Bị từ chối',
    ].filter(Boolean);
});
function detailFromPop() {
    const s = sel.value;
    pop.value?.hide();
    if (s) openDetail(s.row, s.day.date);
}
function editFromPop() {
    const s = sel.value;
    pop.value?.hide();
    if (s) openEdit(s.row, s.day.date, s.cell?.recs ?? []);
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
        pop.value?.hide();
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
        <div class="cc-page cc-wide">
            <section class="app-panel app-fill">
                <div class="app-toolbar cc-toolbar">
                    <div class="cc-datenav">
                        <Button icon="pi pi-chevron-left" text rounded aria-label="Tháng trước" @click="goMonth(-1)" />
                        <strong class="cc-datenav-label">{{ monthLabel(month) }}</strong>
                        <Button icon="pi pi-chevron-right" text rounded aria-label="Tháng sau" :disabled="month >= current" @click="goMonth(1)" />
                    </div>
                    <div class="app-chips" role="tablist" aria-label="Cách xem">
                        <button type="button" role="tab" class="app-chip" :class="{ 'is-on': tab === 'grid' }" :aria-selected="tab === 'grid'" @click="tab = 'grid'">Theo ngày</button>
                        <button type="button" role="tab" class="app-chip" :class="{ 'is-on': tab === 'summary' }" :aria-selected="tab === 'summary'" @click="tab = 'summary'">Tổng hợp</button>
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

                <!-- Theo ngày -->
                <template v-else-if="tab === 'grid'">
                    <p class="cc-muted cc-grid-hint">
                        <i class="pi pi-hand-pointer" aria-hidden="true" />
                        {{ canManage ? 'Bấm vào một ngày để xem lý do sửa, sửa giờ hoặc thêm công.' : 'Bấm vào một ngày để xem chi tiết hoặc xin sửa giờ (quên chấm công, quên điện thoại…).' }}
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
                                <tr v-for="r in data.rows" :key="r.id ?? r.name">
                                    <th scope="row" class="cc-sticky">
                                        <button type="button" class="cc-namebtn is-compact" :disabled="!r.id" @click="openDetail(r)">
                                            <span>
                                                <strong>
                                                    <i v-if="r.lock?.locked" class="pi pi-lock cc-name-lock" role="img" :aria-label="r.lock.text" :title="r.lock.text" />
                                                    {{ r.name }}
                                                </strong>
                                                <small class="cc-namestats">Công: {{ workText(r) }}, Muộn: {{ r.summary.late_count }}, Vắng: {{ r.summary.absent }}</small>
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
                                            'is-unknown': c?.unknown,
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
                                            :class="{ 'is-empty': !c?.in && !isAbsent(r, i), 'is-pending': c?.pending, 'is-sel': popOpen && sel?.row === r && sel?.i === i }"
                                            :title="cellTitle(r, data.days[i], c, isAbsent(r, i))"
                                            :aria-label="cellTitle(r, data.days[i], c, isAbsent(r, i))"
                                            aria-haspopup="dialog"
                                            @click="openCell($event, r, i)"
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
                        <li><span class="cc-sw is-absent">V</span> Vắng</li>
                        <li><span class="cc-sw is-edited" /> Đã sửa / thêm công (bấm để xem lý do)</li>
                        <li><span class="cc-sw is-pending" /> Đang chờ duyệt</li>
                        <li><span class="cc-sw is-late" /> Đi trễ</li>
                        <li><span class="cc-sw is-away" /> Công tác</li>
                        <li><span class="cc-sw is-unknown" /> Chưa rõ vị trí</li>
                        <li><span class="cc-sw is-missing" /> Quên chấm ra</li>
                        <li><span class="cc-sw is-rejected">×</span> Bị từ chối</li>
                        <li><span class="cc-sw is-closed" /> Cửa hàng nghỉ (không tính vắng)</li>
                    </ul>
                </template>

                <!-- Tổng hợp -->
                <div v-else class="cc-tablewrap">
                    <table class="cc-table">
                        <thead>
                            <tr>
                                <th scope="col" class="cc-sticky">Nhân viên</th>
                                <th scope="col">Ngày đi làm</th>
                                <th scope="col">Công</th>
                                <th scope="col">Giờ làm</th>
                                <th scope="col">Vắng</th>
                                <th scope="col">Nửa công</th>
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
                                        <span>
                                            <strong>
                                                <i v-if="r.lock?.locked" class="pi pi-lock cc-name-lock" role="img" :aria-label="r.lock.text" :title="r.lock.text" />
                                                {{ r.name }}
                                            </strong>
                                            <small>{{ modeLabels[r.mode] }}</small>
                                        </span>
                                    </button>
                                </th>
                                <td>{{ r.summary.days }}</td>
                                <td>{{ r.summary.workdays ? num(r.summary.workdays) : '–' }}</td>
                                <td>{{ r.summary.minutes ? duration(r.summary.minutes) : '–' }}</td>
                                <td :class="{ 'is-bad': r.summary.absent }">{{ r.summary.absent ? `${r.summary.absent} ngày` : '–' }}</td>
                                <td :class="{ 'is-warn': r.summary.half_days }">{{ r.summary.half_days ? `${r.summary.half_days} ngày` : '–' }}</td>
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
            </section>
        </div>

        <!-- Khung nhỏ khi bấm một ngày -->
        <Popover ref="pop" class="cc-pop" @show="popOpen = true" @hide="popOpen = false">
            <div v-if="sel" class="cc-pop-body" role="dialog" :aria-label="`${sel.row.name}, ${formatYmd(sel.day.date)}`">
                <p class="cc-pop-title">
                    <strong>{{ sel.row.name }}</strong>
                    <span>{{ WEEKDAY_SHORT[sel.day.weekday] }} {{ formatYmd(sel.day.date) }}</span>
                </p>
                <p v-if="sel.day.closed" class="cc-muted cc-pop-line">Cửa hàng nghỉ{{ sel.day.holiday ? `: ${sel.day.holiday}` : '' }}</p>
                <ul v-if="sel.cell?.recs?.length" class="cc-pop-recs">
                    <li v-for="x in sel.cell.recs" :key="x.id" :class="{ 'is-rejected': x.rejected }">
                        <template v-if="x.shift_name">{{ x.shift_name }}: </template>
                        <template v-if="x.mode === 'daily'">Chấm công lúc <strong>{{ x.in }}</strong></template>
                        <template v-else>Vào <strong>{{ x.in }}</strong> · Ra <strong>{{ x.out ?? '…' }}</strong></template>
                        <span v-if="x.rejected" class="is-bad"> (bị từ chối)</span>
                    </li>
                </ul>
                <p v-else-if="sel.absent" class="cc-pop-line is-bad">Vắng: không chấm công.</p>
                <p v-else class="cc-muted cc-pop-line">Chưa chấm công.</p>
                <p v-if="selTags.length" class="cc-pop-tags">
                    <span v-for="t in selTags" :key="t" class="cc-pop-tag">{{ t }}</span>
                </p>
                <ul v-if="sel.cell?.edits?.length" class="cc-pop-edits" aria-label="Lý do sửa">
                    <li v-for="(e, k) in sel.cell.edits" :key="k"><span class="cc-dot is-inline" aria-hidden="true" /> {{ editText(e) }}</li>
                </ul>
                <p v-if="sel.cell?.pending" class="cc-pop-pending">
                    <span class="cc-ring" aria-hidden="true" />
                    Chờ duyệt: {{ sel.cell.pending.check_in }}{{ sel.cell.pending.check_out ? ` → ${sel.cell.pending.check_out}` : '' }} · “{{ sel.cell.pending.reason }}”
                </p>
                <p v-if="sel.row.lock?.locked" class="cc-muted cc-pop-line">
                    <i class="pi pi-lock" aria-hidden="true" /> Tháng đã chốt công{{ canManage ? '. Mở chốt ở khung Chi tiết.' : ', không sửa được nữa.' }}
                </p>
                <div class="cc-pop-actions">
                    <Button v-if="sel.cell?.count || sel.cell?.pending || (canManage && sel.row.lock?.locked)" label="Chi tiết" icon="pi pi-list" size="small" text @click="detailFromPop" />
                    <Button
                        v-if="canEdit(sel.row, sel.day)"
                        :label="canManage ? (sel.cell?.recs?.length ? 'Sửa' : 'Thêm công') : sel.cell?.pending ? 'Gửi lại yêu cầu' : 'Sửa'"
                        icon="pi pi-pencil"
                        size="small"
                        @click="editFromPop"
                    />
                </div>
            </div>
        </Popover>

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
                    <div><dt>Vắng</dt><dd :class="{ 'is-bad': detail.row.summary.absent }">{{ detail.row.summary.absent }} ngày</dd></div>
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
