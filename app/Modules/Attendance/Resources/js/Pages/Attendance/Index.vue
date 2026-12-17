<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatYmd, longDate, parseYmd } from '@/utils/date';
import DayEditDialog from './Partials/DayEditDialog.vue';
import PetCard from './Partials/PetCard.vue';
import RecordLine from './Partials/RecordLine.vue';
import RequestItem from './Partials/RequestItem.vue';
import { WEEKDAY_SHORT, addMonth, classify, duration, inWindow, meters, monthLabel, num, toRec, useGeolocation } from './attendance';
import './attendance.css';

/**
 * Chấm công của nhân viên (dùng chủ yếu trên điện thoại): lấy vị trí GPS, hiện khoảng cách tới cửa hàng,
 * bấm một nút lớn. Chỉ chấm được khi đã có GPS, trong giờ cho phép, tại cửa hàng
 * (ngoài cửa hàng: chỉ người được cấp quyền công tác, bấm là ghi luôn).
 * Hiện địa chỉ đang đứng (tra OpenStreetMap / Google Maps theo Cài đặt), tại cửa hàng cũng vậy.
 * Chấm sai / quên chấm: bấm "Xin sửa" ở ngày đó để gửi yêu cầu cho quản lý duyệt.
 *
 * Bố cục theo bản thiết kế đã chốt (17/12/2026): thẻ chấm công, thẻ thú, thẻ tháng; điện thoại 1 cột,
 * từ máy tính bảng 2 cột (trái: chấm công + tháng, phải: thú), phần còn lại cả hàng bên dưới.
 */
const props = defineProps({
    me: { type: Object, required: true }, // { id, mode, mode_label, start_time, half_after, allow_away }
    shop: { type: Object, required: true }, // { lat, lng, radius, address, geocode, punch_from, punch_to }
    today: { type: Object, required: true },
    month: { type: Object, required: true }, // { value, current, summary, records }
    requests: { type: Array, default: () => [] }, // yêu cầu sửa giờ gần đây của tôi
    serverTime: { type: String, required: true },
    canBoard: { type: Boolean, default: false },
    canSettings: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    pet: { type: Object, default: null }, // game nuôi thú (null = tắt / không cần chấm công)
});

const toast = useToast();
const { geo, start: startGeo, refresh: refreshGeo } = useGeolocation();
onMounted(startGeo);

/* ---------- Đồng hồ theo giờ server ---------- */
const offset = new Date(props.serverTime).getTime() - Date.now();
const now = ref(new Date(Date.now() + offset));
const clock = setInterval(() => (now.value = new Date(Date.now() + offset)), 1000);
onBeforeUnmount(() => clearInterval(clock));
const two = (n) => String(n).padStart(2, '0');
const clockText = computed(() => `${two(now.value.getHours())}:${two(now.value.getMinutes())}`);
const secText = computed(() => two(now.value.getSeconds()));

/* ---------- Vị trí ---------- */
const hasShop = computed(() => props.shop.lat != null && props.shop.lng != null);
const where = computed(() => classify(geo.coords, props.shop));
// Chip vị trí: màu xanh tại cửa hàng, vàng ở xa, xám khi chưa có / chưa chắc, đỏ khi lỗi GPS
const chip = computed(() => {
    const c = geo.coords;
    if (!c) {
        return geo.status === 'error' ? { cls: 'is-error', text: 'Chưa lấy được vị trí' } : { cls: 'is-wait', text: 'Đang lấy vị trí…', spin: true };
    }
    const w = where.value;
    if (!hasShop.value) return { cls: 'is-wait', text: `Đã lấy vị trí · sai số ${meters(c.accuracy)}` };
    if (w.place === 'office') return { cls: 'is-office', text: `Tại cửa hàng · cách ${meters(w.distance)}` };
    if (w.place === 'away') return { cls: 'is-away', text: `Ngoài cửa hàng · cách ${meters(w.distance)}` };
    return { cls: 'is-unknown', text: `Chưa chắc chắn · cách ${meters(w.distance)}, sai số ${meters(c.accuracy)}` };
});

// Địa chỉ đang đứng: tra theo nguồn ở Cài đặt, cả khi ở cửa hàng (cùng chỗ ~10 m chỉ tra một lần)
const liveAddress = ref('');
let lastKey = '';
let geoTimer = null;
watch(
    () => [geo.coords, where.value.place],
    () => {
        clearTimeout(geoTimer);
        const c = geo.coords;
        if (!c || !props.shop.geocode) return;
        const key = `${c.lat.toFixed(4)},${c.lng.toFixed(4)}`;
        if (key === lastKey) return;
        geoTimer = setTimeout(async () => {
            lastKey = key;
            try {
                const res = await fetch(route('attendance.geocode', { lat: c.lat, lng: c.lng }), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                liveAddress.value = res.ok ? ((await res.json()).address ?? '') : '';
            } catch {
                liveAddress.value = '';
            }
        }, 1200);
    },
);
onBeforeUnmount(() => clearTimeout(geoTimer));
const addressText = computed(() => {
    if (!geo.coords) return '';
    return liveAddress.value || (where.value.place === 'office' ? props.shop.address ?? '' : '');
});

/* ---------- Nút chính ---------- */
const openShift = computed(() => props.today.shifts.find((s) => s.record?.state === 'open'));
const suggested = computed(() => props.today.shifts.find((s) => s.id === props.today.suggested_shift_id));
const action = computed(() => {
    const t = props.today;
    if (props.me.mode === 'daily') {
        const done = t.records.find((r) => r.status !== 'rejected');
        return t.next === 'done' ? { kind: 'done', label: `Đã chấm vào ${done?.in.at ?? ''}`.trim() } : { kind: 'in', label: 'Chấm công vào' };
    }
    if (t.next === 'out') {
        const at = t.records.find((r) => r.id === t.open_id)?.in.at ?? '';
        const shift = props.me.mode === 'shift' ? openShift.value?.name : '';
        return { kind: 'out', label: 'Chấm công ra', sub: [shift, at && `vào lúc ${at}`].filter(Boolean).join(' · '), recordId: t.open_id };
    }
    if (props.me.mode === 'shift') {
        return suggested.value
            ? { kind: 'in', label: 'Chấm công vào', sub: `${suggested.value.name} · ${suggested.value.start} – ${suggested.value.end}`, shiftId: suggested.value.id }
            : { kind: 'pick', label: 'Chọn ca bên dưới để vào ca' };
    }
    return { kind: 'in', label: 'Chấm công vào' };
});

// Lý do chưa chấm được (null = chấm được): ngoài giờ cho phép, chưa có GPS, vị trí chưa rõ, ở ngoài mà không có quyền công tác
const windowText = computed(() => [props.shop.punch_from && `từ ${props.shop.punch_from}`, props.shop.punch_to && `đến ${props.shop.punch_to}`].filter(Boolean).join(' '));
const block = computed(() => {
    if (!inWindow(clockText.value, props.shop.punch_from, props.shop.punch_to)) return `Chỉ chấm công được ${windowText.value}.`;
    if (!geo.coords) return geo.status === 'error' ? 'Cần có vị trí GPS mới chấm công được.' : 'Đang lấy vị trí GPS…'; // lỗi GPS đã ghi dưới chip vị trí
    if (!hasShop.value) return null;
    const w = where.value;
    if (w.place === 'unknown') return `Vị trí chưa đủ chính xác (sai số ${meters(geo.coords.accuracy)}). Ra chỗ thoáng hoặc bật Wi‑Fi, chờ vài giây.`;
    if (w.place === 'away' && !props.me.allow_away) return `Bạn đang cách cửa hàng ${meters(w.distance)}. Bạn chưa được cấp quyền công tác nên chỉ chấm công được tại cửa hàng.`;
    return null;
});
const locked = computed(() => action.value.kind === 'pick' || (action.value.kind !== 'done' && !!block.value));

const submitting = ref(false);
function punch(kind, extra = {}) {
    if (submitting.value || block.value) return;
    const c = geo.coords;
    submitting.value = true;
    router.post(route('attendance.punch'), { action: kind === 'out' ? 'out' : 'in', ...extra, lat: c.lat, lng: c.lng, accuracy: c.accuracy }, {
        preserveScroll: true,
        onError: (errors) => toast.add({ severity: 'error', summary: errors.action ?? Object.values(errors)[0] ?? 'Không chấm công được.', life: 6000 }),
        onFinish: () => (submitting.value = false),
    });
}

/* ---------- Tháng ---------- */
const days = computed(() => {
    const map = new Map();
    for (const r of props.month.records) {
        if (!map.has(r.date)) map.set(r.date, []);
        map.get(r.date).push(r);
    }
    // Hôm nay đã có thẻ riêng nên không lặp lại
    return [...map.entries()]
        .filter(([date]) => date !== props.today.date)
        .sort((a, b) => (a[0] < b[0] ? 1 : -1))
        .map(([date, records]) => ({ date, records }));
});
const weekday = (ymd) => WEEKDAY_SHORT[((parseYmd(ymd).getDay() + 6) % 7) + 1];
function goMonth(n) {
    router.get(route('attendance.index'), { month: addMonth(props.month.value, n) }, { preserveState: true, preserveScroll: true, only: ['month'] });
}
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

/* ---------- Xin sửa giờ một ngày ---------- */
const edit = ref({ open: false, date: '', records: [] });
function openEdit(date, records) {
    edit.value = { open: true, date, records: records.map(toRec) };
}
</script>

<template>
    <Head title="Chấm công" />
    <AppLayout title="Chấm công">
        <div class="cc-page cc-home" :class="{ 'has-pet': pet }">
            <!-- Tiêu đề chỉ hiện khi thanh trên quá hẹp, tiêu đề trên đó bị cắt (dưới 1024px) -->
            <header class="cc-top">
                <h2 class="cc-top-title">Chấm công</h2>
                <Link v-if="pet" :href="route('attendance.garden')" class="cc-pill">
                    Vườn thú
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                </Link>
            </header>

            <!-- Thẻ 1: chấm công hôm nay -->
            <section class="cc-card cc-hero" aria-labelledby="cc-hero-title">
                <h2 id="cc-hero-title" class="cc-sr">Chấm công hôm nay</h2>
                <p id="cc-now" class="cc-time" aria-live="off">{{ clockText }}:{{ secText }}</p>
                <p class="cc-date">{{ longDate(today.date) }}</p>

                <div class="cc-loc" role="status">
                    <p class="cc-chip" :class="chip.cls">
                        <i v-if="chip.spin" class="pi pi-spin pi-spinner" aria-hidden="true" />
                        <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21Z" />
                            <circle cx="12" cy="9.5" r="2.5" />
                        </svg>
                        <span>{{ chip.text }}</span>
                    </p>
                    <Button
                        v-if="geo.status !== 'locating'"
                        class="cc-loc-btn"
                        icon="pi pi-refresh"
                        text
                        rounded
                        aria-label="Lấy lại vị trí"
                        @click="refreshGeo"
                    />
                </div>
                <p v-if="geo.coords && geo.status === 'locating'" class="cc-loc-sub">Đang lấy vị trí chính xác hơn…</p>
                <p v-if="addressText" class="cc-loc-sub">{{ addressText }}</p>
                <p v-if="!geo.coords && geo.status === 'error'" class="cc-loc-sub is-error">{{ geo.error }}</p>
                <p v-if="!hasShop" class="cc-warn">
                    <i class="pi pi-info-circle" aria-hidden="true" /> Cửa hàng chưa cài vị trí nên lần chấm sẽ ghi là “Chưa rõ vị trí”.
                    <Link v-if="canSettings" :href="route('attendance.settings')">Cài vị trí</Link>
                </p>

                <button
                    type="button"
                    class="cc-big"
                    :class="[`is-${action.kind}`, { 'is-locked': locked }]"
                    :disabled="action.kind === 'done' || action.kind === 'pick' || submitting || !!block"
                    :aria-describedby="block && action.kind !== 'done' ? 'cc-block' : undefined"
                    @click="punch(action.kind, { shift_id: action.shiftId ?? null, record_id: action.recordId ?? null })"
                >
                    <i v-if="submitting" class="pi pi-spin pi-spinner" aria-hidden="true" />
                    <i v-else-if="action.kind === 'done'" class="pi pi-check" aria-hidden="true" />
                    <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M12 7v5l3 2" />
                    </svg>
                    <span>{{ action.label }}</span>
                </button>
                <p v-if="action.sub" class="cc-act-sub">{{ action.sub }}</p>
                <p v-if="block && action.kind !== 'done'" id="cc-block" class="cc-block" role="status">
                    <i class="pi pi-lock" aria-hidden="true" /> {{ block }}
                </p>

                <!-- Theo ca: các ca hôm nay -->
                <ul v-if="me.mode === 'shift' && today.shifts.length" class="cc-shifts" aria-label="Các ca hôm nay">
                    <li v-for="sh in today.shifts" :key="sh.id" :class="{ 'is-suggested': sh.id === today.suggested_shift_id && !sh.record }">
                        <div>
                            <strong>{{ sh.name }}</strong>
                            <small>{{ sh.start }} – {{ sh.end }} · {{ num(sh.workday) }} công</small>
                        </div>
                        <span v-if="sh.record?.state === 'open'" class="cc-shift-state">Vào {{ sh.record.in.at }}</span>
                        <span v-else-if="sh.record" class="cc-shift-state is-done">{{ sh.record.in.at }} → {{ sh.record.out?.at ?? '…' }}</span>
                        <Button
                            v-if="sh.record?.state === 'open'"
                            label="Ra ca"
                            size="small"
                            severity="secondary"
                            :disabled="submitting || !!block"
                            @click="punch('out', { record_id: sh.record.id })"
                        />
                        <Button v-else-if="!sh.record" label="Vào ca" size="small" outlined :disabled="submitting || !!block" @click="punch('in', { shift_id: sh.id })" />
                    </li>
                </ul>
                <p v-else-if="me.mode === 'shift'" class="cc-warn"><i class="pi pi-info-circle" aria-hidden="true" /> Cửa hàng chưa khai báo ca làm việc.</p>

                <p class="cc-meta">
                    {{ me.mode_label }}<template v-if="me.mode !== 'shift'"> · giờ vào {{ me.start_time }}</template>
                    <template v-if="me.half_after"><br />Chấm công sau {{ me.half_after }} chỉ tính nửa công.</template>
                </p>
            </section>

            <PetCard v-if="pet" :pet="pet" />

            <!-- Thẻ 3: số liệu tháng -->
            <section class="cc-card cc-month" aria-labelledby="cc-month-title">
                <header class="cc-month-head">
                    <h2 id="cc-month-title">{{ monthLabel(month.value) }}</h2>
                    <Button icon="pi pi-chevron-left" text rounded aria-label="Tháng trước" @click="goMonth(-1)" />
                    <Button icon="pi pi-chevron-right" text rounded aria-label="Tháng sau" :disabled="month.value >= month.current" @click="goMonth(1)" />
                </header>
                <dl class="cc-nums">
                    <div><dt>{{ workBox.label }}</dt><dd>{{ workBox.value }}</dd></div>
                    <div><dt>Muộn</dt><dd>{{ s.late_count ?? 0 }}</dd></div>
                    <div><dt>Vắng</dt><dd :class="{ 'is-bad': s.absent }">{{ s.absent ?? 0 }}</dd></div>
                </dl>
                <p class="cc-extra">
                    <template v-for="(x, i) in extraStats" :key="i"><template v-if="i"> · </template><span :class="{ 'is-bad': x.bad }">{{ x.text }}</span></template>
                </p>
            </section>

            <!-- Các phần khác: cả hàng bên dưới -->
            <section v-if="today.records.length" class="cc-card cc-sec" aria-labelledby="cc-today-title">
                <h2 id="cc-today-title" class="cc-h cc-h-row">
                    Hôm nay
                    <Button :label="canManage ? 'Sửa' : 'Xin sửa'" icon="pi pi-pencil" size="small" text class="cc-day-edit" @click="openEdit(today.date, today.records)" />
                </h2>
                <RecordLine v-for="r in today.records" :key="r.id" :record="r" />
            </section>

            <section v-if="requests.length" class="cc-card cc-sec cc-reqs" aria-labelledby="cc-req-title">
                <h2 id="cc-req-title" class="cc-h"><i class="pi pi-inbox" aria-hidden="true" /> Yêu cầu sửa giờ của tôi</h2>
                <RequestItem v-for="q in requests" :key="q.id" :request="q" own />
            </section>

            <section class="cc-card cc-sec cc-history" aria-labelledby="cc-history-title">
                <header class="cc-sec-head">
                    <h2 id="cc-history-title" class="cc-h">Lịch sử {{ monthLabel(month.value).toLowerCase() }}</h2>
                    <Link :href="route('attendance.timesheet', { month: month.value })" class="cc-link"><i class="pi pi-table" aria-hidden="true" /> Bảng công</Link>
                </header>
                <p class="cc-muted cc-month-tip">
                    <i class="pi pi-info-circle" aria-hidden="true" /> Chấm sai giờ: bấm “Xin sửa” ở ngày đó. Quên chấm cả ngày: mở
                    <Link :href="route('attendance.timesheet', { month: month.value })">Bảng công</Link>, bấm vào ngày đó.
                </p>
                <p v-if="!days.length" class="cc-empty">{{ month.records.length ? 'Chưa có lượt chấm công nào khác trong tháng.' : 'Chưa có lượt chấm công nào trong tháng.' }}</p>
                <ol v-else class="cc-days">
                    <li v-for="d in days" :key="d.date">
                        <p class="cc-day">
                            <strong>{{ weekday(d.date) }}</strong> {{ formatYmd(d.date).slice(0, 5) }}
                            <Tag v-if="d.date === today.date" value="Hôm nay" severity="info" />
                            <Button :label="canManage ? 'Sửa' : 'Xin sửa'" icon="pi pi-pencil" size="small" text class="cc-day-edit" @click="openEdit(d.date, d.records)" />
                        </p>
                        <RecordLine v-for="r in d.records" :key="r.id" :record="r" />
                    </li>
                </ol>
            </section>
        </div>

        <DayEditDialog
            v-model:visible="edit.open"
            :date="edit.date"
            :userId="me.id"
            :userName="me.name"
            :mode="me.mode"
            :records="edit.records"
            :shifts="today.shifts"
            :asManager="canManage"
        />
    </AppLayout>
</template>
