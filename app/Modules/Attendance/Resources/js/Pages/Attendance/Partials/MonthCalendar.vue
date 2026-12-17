<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import AppDialog from '@/Components/AppDialog.vue';
import { longDate } from '@/utils/date';
import { WEEKDAY_SHORT, addMonth, duration, monthLabel, num, toRec } from '../attendance';
import CalendarDayInfo from './CalendarDayInfo.vue';
import DayEditDialog from './DayEditDialog.vue';

/**
 * Lịch tháng của tôi trên trang Chấm công (thay cho "Hôm nay" + "Lịch sử tháng", 17/12/2026).
 * Trên cùng: Công / Muộn / Vắng của tháng. Mỗi ô ngày: giờ vào, giờ ra; màu theo trạng thái server tính
 * (xanh đúng giờ, vàng muộn / về sớm, đỏ vắng, xám nghỉ), "CT" công tác, "Lễ" ngày lễ, chấm vàng = đã sửa,
 * viền nét đứt = đang chờ duyệt yêu cầu sửa.
 * Máy tính (có chuột): rê chuột vào ngày hiện khung chi tiết, bấm để giữ khung. Điện thoại, máy tính bảng: chạm mở khung trượt từ dưới lên.
 * Chốt công (quyết định #95): từ ngày làm việc cuối tháng tới hết ngày 5 tháng sau, đầu thẻ có nút "Chốt công tháng M"
 * (hộp xác nhận ghi Công / Muộn / Vắng). Tháng đã chốt: ổ khóa + "Đã chốt lúc …", không còn Sửa / Xin sửa.
 */
const props = defineProps({
    month: { type: Object, required: true }, // { value, current, summary, days, records, requests }
    me: { type: Object, required: true }, // { id, name, mode }
    shifts: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
    requestFrom: { type: String, default: '' }, // nhân viên chỉ xin sửa từ ngày này
    lockOffer: { type: Object, default: null }, // { month, label, deadline, summary, pending }: tháng tự chốt được lúc này
});
const toast = useToast();

/* ---------- Số liệu tháng ---------- */
const s = computed(() => props.month.summary ?? {});
// 3 ô chính: Công (theo giờ: Giờ làm) / Muộn / Vắng; số phụ (chỉ khi có) ghi một dòng nhỏ bên dưới
const workBox = computed(() =>
    props.me.mode === 'hours' ? { value: `${num(Math.round((s.value.minutes ?? 0) / 6) / 10)}h`, label: 'Giờ làm' } : { value: num(s.value.workdays), label: 'Công' },
);
const extraStats = computed(() => {
    const x = s.value;
    return [
        { text: `Đi làm ${x.days ?? 0} ngày` },
        x.minutes && props.me.mode !== 'hours' ? { text: `${duration(x.minutes)} làm việc` } : null,
        x.half_days ? { text: `Nửa công ${x.half_days} ngày` } : null,
        x.away_days ? { text: `Công tác ${x.away_days} ngày` } : null,
        x.missing_out ? { text: `Quên chấm ra ${x.missing_out}`, bad: true } : null,
        x.rejected ? { text: `Bị từ chối ${x.rejected}`, bad: true } : null,
    ].filter(Boolean);
});

// Đổi tháng: chỉ tải lại phần tháng, giữ ngày đang xem ở phần Theo ngày (?date=)
function goMonth(n) {
    const q = Object.fromEntries(new URLSearchParams(window.location.search));
    const m = addMonth(props.month.value, n);
    if (m === props.month.current) delete q.month;
    else q.month = m;
    close();
    router.get(route('attendance.index'), q, { preserveState: true, preserveScroll: true, only: ['month'] });
}

/* ---------- Ô ngày ---------- */
const lead = computed(() => (props.month.days[0]?.weekday ?? 1) - 1); // số ô trống trước ngày 1 (tuần bắt đầu thứ Hai)
const group = (list) => {
    const map = new Map();
    for (const x of list ?? []) {
        if (!map.has(x.date)) map.set(x.date, []);
        map.get(x.date).push(x);
    }
    return map;
};
const recsByDate = computed(() => group(props.month.records));
const reqsByDate = computed(() => group(props.month.requests));
const recsOf = (d) => recsByDate.value.get(d.date) ?? [];
const reqsOf = (d) => reqsByDate.value.get(d.date) ?? [];

const tagOf = (d) => (d.away ? 'CT' : d.holiday ? 'Lễ' : '');
const cellLabel = (d) =>
    [
        `${longDate(d.date)}: ${d.label}`,
        d.in && (d.out ? `vào ${d.in}, ra ${d.out}` : `chấm ${d.in}`),
        d.more && `thêm ${d.more} lượt`,
        d.away && 'công tác',
        d.holiday && `lễ ${d.holiday}`,
        d.edits.length && 'đã sửa',
        d.pending && 'đang chờ duyệt yêu cầu sửa',
    ]
        .filter(Boolean)
        .join(', ');

// Sửa: quản lý sửa ngày của mình luôn; nhân viên xin sửa trong khoảng cho phép, đang có yêu cầu chờ duyệt thì hủy yêu cầu đó trước
const locked = computed(() => !!props.month.lock?.locked);
function editLabel(d) {
    if (!d || d.future || locked.value) return '';
    if (props.canManage) return 'Sửa';
    if (d.date < props.requestFrom || reqsOf(d).some((q) => q.status === 'pending')) return '';
    return 'Xin sửa';
}

/* ---------- Khung chi tiết ---------- */
const fine = ref(false); // có chuột: rê để xem; không: chạm mở khung trượt
const wrapEl = ref();
const panelEl = ref();
const selDate = ref(null);
const pinned = ref(false);
const pos = ref({});
const selDay = computed(() => props.month.days.find((d) => d.date === selDate.value) ?? null);
const sheetDate = ref(null);
const sheetDay = computed(() => props.month.days.find((d) => d.date === sheetDate.value) ?? null);

let showTimer = null;
let hideTimer = null;
let lastCell = null;
function place(el) {
    const wrap = wrapEl.value;
    if (!wrap || !el) return;
    const w = wrap.clientWidth;
    const pw = Math.min(352, w);
    const left = Math.max(0, Math.min(el.offsetLeft + el.offsetWidth / 2 - pw / 2, w - pw));
    // Ô ở nửa dưới lịch: khung mở lên trên để không che phần bên dưới / tràn khỏi màn hình
    const above = el.offsetTop > wrap.clientHeight / 2;
    pos.value = above
        ? { left: `${left}px`, bottom: `${wrap.clientHeight - el.offsetTop + 6}px`, width: `${pw}px` }
        : { left: `${left}px`, top: `${el.offsetTop + el.offsetHeight + 6}px`, width: `${pw}px` };
}
function hoverIn(d, ev) {
    if (!fine.value || pinned.value) return;
    clearTimeout(hideTimer);
    clearTimeout(showTimer);
    const el = ev.currentTarget;
    showTimer = setTimeout(
        () => {
            selDate.value = d.date;
            place(el);
        },
        selDate.value ? 0 : 150,
    );
}
function hoverOut() {
    clearTimeout(showTimer);
    if (fine.value && !pinned.value) hideTimer = setTimeout(close, 180);
}
function panelIn() {
    clearTimeout(hideTimer);
}
function tap(d, ev) {
    if (!fine.value) {
        sheetDate.value = d.date;
        return;
    }
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
    if (pinned.value && selDate.value === d.date) {
        close();
        return;
    }
    lastCell = ev.currentTarget;
    selDate.value = d.date;
    pinned.value = true;
    place(lastCell);
    if (ev.detail === 0) nextTick(() => panelEl.value?.focus()); // mở bằng bàn phím: đưa con trỏ vào khung
}
function close(returnFocus = false) {
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
    selDate.value = null;
    pinned.value = false;
    if (returnFocus) lastCell?.focus();
}
function onDocDown(e) {
    if (!pinned.value || panelEl.value?.contains(e.target) || e.target.closest?.('.cc-cal-day')) return;
    close();
}
function onKey(e) {
    if (e.key === 'Escape' && selDate.value && !edit.value.open) close(true);
}

let mq = null;
const onMq = () => {
    fine.value = mq.matches;
    close();
};
onMounted(() => {
    mq = window.matchMedia('(hover: hover) and (pointer: fine)');
    fine.value = mq.matches;
    mq.addEventListener('change', onMq);
    document.addEventListener('pointerdown', onDocDown);
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    mq?.removeEventListener('change', onMq);
    document.removeEventListener('pointerdown', onDocDown);
    document.removeEventListener('keydown', onKey);
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
});

/* ---------- Chốt công ---------- */
const lockOpen = ref(false);
const lockBusy = ref(false);
const offerMonth = computed(() => (props.lockOffer ? Number(props.lockOffer.month.slice(5)) : 0));
const offerStats = computed(() => {
    const x = props.lockOffer?.summary ?? {};
    return [
        props.me.mode === 'hours' ? { label: 'Giờ làm', value: `${num(Math.round((x.minutes ?? 0) / 6) / 10)}h` } : { label: 'Công', value: num(x.workdays ?? 0) },
        { label: 'Muộn', value: x.late_count ?? 0 },
        { label: 'Vắng', value: x.absent ?? 0, bad: !!x.absent },
    ];
});
function lockMonth() {
    if (lockBusy.value || props.lockOffer?.pending) return;
    lockBusy.value = true;
    router.post(route('attendance.lock'), { month: props.lockOffer.month }, {
        preserveScroll: true,
        onSuccess: () => (lockOpen.value = false),
        onError: (e) => toast.add({ severity: 'error', summary: e.month ?? Object.values(e)[0] ?? 'Không chốt được.', life: 6000 }),
        onFinish: () => (lockBusy.value = false),
    });
}

/* ---------- Sửa / Xin sửa một ngày ---------- */
const edit = ref({ open: false, date: '', records: [] });
function openEdit(d) {
    close();
    sheetDate.value = null;
    edit.value = { open: true, date: d.date, records: recsOf(d).map(toRec) };
}
</script>

<template>
    <section class="cc-card cc-cal" aria-labelledby="cc-cal-title">
        <div v-if="lockOffer" class="cc-lock-offer">
            <p>
                <strong>Đến lúc chốt công tháng {{ offerMonth }}</strong>
                <small>Chốt trước hết ngày {{ lockOffer.deadline }}, sau đó app tự chốt.</small>
            </p>
            <Button :label="`Chốt công tháng ${offerMonth}`" icon="pi pi-lock" @click="lockOpen = true" />
        </div>
        <header class="cc-month-head">
            <h2 id="cc-cal-title">
                <i v-if="locked" class="pi pi-lock cc-lock-ic" aria-hidden="true" />{{ monthLabel(month.value) }}
            </h2>
            <Button icon="pi pi-chevron-left" text rounded aria-label="Tháng trước" @click="goMonth(-1)" />
            <Button icon="pi pi-chevron-right" text rounded aria-label="Tháng sau" :disabled="month.value >= month.current" @click="goMonth(1)" />
        </header>
        <p v-if="locked" class="cc-lock-note">{{ month.lock.text }} · không sửa được nữa</p>
        <dl class="cc-nums">
            <div><dt>{{ workBox.label }}</dt><dd>{{ workBox.value }}</dd></div>
            <div><dt>Muộn</dt><dd>{{ s.late_count ?? 0 }}</dd></div>
            <div><dt>Vắng</dt><dd :class="{ 'is-bad': s.absent }">{{ s.absent ?? 0 }}</dd></div>
        </dl>
        <p class="cc-extra">
            <template v-for="(x, i) in extraStats" :key="i"><template v-if="i"> · </template><span :class="{ 'is-bad': x.bad }">{{ x.text }}</span></template>
        </p>

        <div ref="wrapEl" class="cc-cal-wrap">
            <ol class="cc-cal-week" aria-hidden="true">
                <li v-for="w in 7" :key="w">{{ WEEKDAY_SHORT[w] }}</li>
            </ol>
            <ol class="cc-cal-grid" :aria-label="`Các ngày ${monthLabel(month.value).toLowerCase()}`">
                <li v-for="i in lead" :key="`x${i}`" class="cc-cal-blank" aria-hidden="true" />
                <li v-for="d in month.days" :key="d.date">
                    <div v-if="d.future" class="cc-cal-day is-future" :class="{ 'is-off': d.closed }" :title="d.holiday ? `Lễ: ${d.holiday}` : undefined">
                        <span class="cc-cal-top"><span class="cc-cal-n">{{ d.day }}</span><span v-if="d.holiday" class="cc-cal-tag">Lễ</span></span>
                    </div>
                    <button
                        v-else
                        type="button"
                        class="cc-cal-day"
                        :class="[`is-${d.state}`, { 'is-today': d.today, 'is-pending': d.pending, 'is-sel': selDate === d.date || sheetDate === d.date }]"
                        :aria-label="cellLabel(d)"
                        :aria-expanded="fine ? selDate === d.date && pinned : undefined"
                        @mouseenter="hoverIn(d, $event)"
                        @mouseleave="hoverOut"
                        @click="tap(d, $event)"
                    >
                        <span class="cc-cal-top">
                            <span class="cc-cal-n">{{ d.day }}</span>
                            <span v-if="tagOf(d) || d.more" class="cc-cal-tag">{{ tagOf(d) }}<template v-if="d.more">+{{ d.more }}</template></span>
                        </span>
                        <span v-if="d.in" class="cc-cal-t">{{ d.in }}</span>
                        <span v-if="d.out" class="cc-cal-t">{{ d.out }}</span>
                        <span v-else-if="d.state === 'absent'" class="cc-cal-t">Vắng</span>
                        <i v-if="d.edits.length" class="cc-cal-dot" aria-hidden="true" />
                    </button>
                </li>
            </ol>

            <!-- Máy tính: khung nổi cạnh ô ngày -->
            <div
                v-if="fine && selDay"
                ref="panelEl"
                class="cc-cal-panel"
                :class="{ 'is-pinned': pinned }"
                :style="pos"
                role="dialog"
                :aria-label="longDate(selDay.date)"
                tabindex="-1"
                @mouseenter="panelIn"
                @mouseleave="hoverOut"
            >
                <Button v-if="pinned" class="cc-cal-close" icon="pi pi-times" text rounded size="small" aria-label="Đóng" @click="close(true)" />
                <CalendarDayInfo
                    :day="selDay"
                    :records="recsOf(selDay)"
                    :requests="reqsOf(selDay)"
                    :editLabel="editLabel(selDay)"
                    :locked="locked && !selDay.future"
                    @edit="openEdit(selDay)"
                />
            </div>
        </div>

        <ul class="cc-cal-legend" aria-label="Chú thích lịch">
            <li><i class="is-ontime" aria-hidden="true" />Đúng giờ</li>
            <li><i class="is-late" aria-hidden="true" />Muộn, về sớm</li>
            <li><i class="is-absent" aria-hidden="true" />Vắng</li>
            <li><i class="is-off" aria-hidden="true" />Nghỉ, lễ</li>
            <li><b>CT</b>Công tác</li>
            <li><i class="cc-cal-dot" aria-hidden="true" />Đã sửa</li>
            <li><i class="is-pending" aria-hidden="true" />Chờ duyệt</li>
        </ul>
        <p class="cc-cal-foot">
            <span class="cc-muted">{{ fine ? 'Rê chuột vào một ngày để xem nơi chấm; bấm để giữ khung và sửa.' : 'Chạm vào một ngày để xem nơi chấm và sửa.' }}</span>
            <Link :href="route('attendance.timesheet', { month: month.value })" class="cc-link"><i class="pi pi-table" aria-hidden="true" /> Bảng công</Link>
        </p>

        <!-- Điện thoại, máy tính bảng: khung trượt từ dưới lên -->
        <Drawer
            :visible="!!sheetDay"
            position="bottom"
            class="cc-cal-sheet"
            :header="sheetDay ? longDate(sheetDay.date) : ''"
            :style="{ height: 'auto', maxHeight: '85vh' }"
            @update:visible="(v) => !v && (sheetDate = null)"
        >
            <CalendarDayInfo
                v-if="sheetDay"
                :day="sheetDay"
                :records="recsOf(sheetDay)"
                :requests="reqsOf(sheetDay)"
                :editLabel="editLabel(sheetDay)"
                :locked="locked && !sheetDay.future"
                :showTitle="false"
                @edit="openEdit(sheetDay)"
            />
        </Drawer>

        <!-- Hộp xác nhận chốt công -->
        <AppDialog
            v-model:visible="lockOpen"
            :header="lockOffer ? `Chốt công ${lockOffer.label.toLowerCase()}` : ''"
            class="cc-cal-sheet cc-lock-dialog"
            :style="{ width: '26rem' }"
        >
            <template v-if="lockOffer">
                <dl class="cc-nums">
                    <div v-for="x in offerStats" :key="x.label"><dt>{{ x.label }}</dt><dd :class="{ 'is-bad': x.bad }">{{ x.value }}</dd></div>
                </dl>
                <p v-if="lockOffer.pending" class="cc-lock-warn" role="alert">
                    <i class="pi pi-exclamation-triangle" aria-hidden="true" />
                    Còn {{ lockOffer.pending }} yêu cầu sửa đang chờ duyệt. Chờ quản lý duyệt hoặc hủy yêu cầu rồi mới chốt được.
                </p>
                <p class="cc-lock-text"><i class="pi pi-lock" aria-hidden="true" /> Sau khi chốt không xin sửa được nữa.</p>
            </template>
            <template #footer>
                <div class="dialog-actions">
                    <Button label="Hủy" severity="secondary" text @click="lockOpen = false" />
                    <Button label="Chốt" icon="pi pi-lock" :loading="lockBusy" :disabled="!!lockOffer?.pending" @click="lockMonth" />
                </div>
            </template>
        </AppDialog>

        <DayEditDialog
            v-model:visible="edit.open"
            :date="edit.date"
            :userId="me.id"
            :userName="me.name"
            :mode="me.mode"
            :records="edit.records"
            :shifts="shifts"
            :asManager="canManage"
        />
    </section>
</template>
