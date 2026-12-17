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
import { PLACE_ICON, WEEKDAY_SHORT, addMonth, classify, duration, inWindow, meters, monthLabel, num, toRec, useGeolocation } from './attendance';
import './attendance.css';

/**
 * Chấm công của nhân viên (dùng chủ yếu trên điện thoại): lấy vị trí GPS, hiện khoảng cách tới cửa hàng,
 * bấm một nút lớn. Ngoài bán kính thì hỏi lại "ghi nhận công tác?"; không lấy được vị trí vẫn cho chấm (chưa rõ vị trí).
 * Chỉ chấm được khi đã có GPS, trong giờ cho phép, tại cửa hàng (ngoài cửa hàng: chỉ người được cấp quyền công tác, bấm là ghi luôn).
 * Hiện địa chỉ đang đứng (tra OpenStreetMap / Google Maps theo Cài đặt), tại cửa hàng cũng vậy.
 * Chấm sai / quên chấm: bấm "Xin sửa" ở ngày đó để gửi yêu cầu cho quản lý duyệt.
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
const whereText = computed(() => {
    if (!geo.coords) return '';
    const w = where.value;
    if (!hasShop.value) return `Đã lấy vị trí (sai số ${meters(geo.coords.accuracy)})`;
    if (w.place === 'office') return `Bạn đang ở cửa hàng (cách ${meters(w.distance)})`;
    if (w.place === 'away') return `Bạn đang cách cửa hàng ${meters(w.distance)}`;
    return `Chưa chắc chắn: cách ${meters(w.distance)}, sai số ${meters(geo.coords.accuracy)}`;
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
        return t.next === 'done'
            ? { kind: 'done', label: `Đã chấm công lúc ${done?.in.at ?? ''}`, icon: 'pi pi-check' }
            : { kind: 'in', label: 'Chấm công', icon: 'pi pi-map-marker' };
    }
    if (t.next === 'out') {
        const name = props.me.mode === 'shift' ? openShift.value?.name ?? 'ca' : 'ca';
        return { kind: 'out', label: `Ra ${name}`, sub: `Vào lúc ${t.records.find((r) => r.id === t.open_id)?.in.at ?? ''}`, icon: 'pi pi-sign-out', recordId: t.open_id };
    }
    if (props.me.mode === 'shift') {
        return suggested.value
            ? { kind: 'in', label: `Vào ${suggested.value.name}`, sub: `${suggested.value.start} – ${suggested.value.end}`, icon: 'pi pi-sign-in', shiftId: suggested.value.id }
            : { kind: 'pick', label: 'Chọn ca bên dưới để vào ca', icon: 'pi pi-list' };
    }
    return { kind: 'in', label: 'Vào ca', icon: 'pi pi-sign-in' };
});

// Lý do chưa chấm được (null = chấm được): ngoài giờ cho phép, chưa có GPS, vị trí chưa rõ, ở ngoài mà không có quyền công tác
const windowText = computed(() => [props.shop.punch_from && `từ ${props.shop.punch_from}`, props.shop.punch_to && `đến ${props.shop.punch_to}`].filter(Boolean).join(' '));
const block = computed(() => {
    if (!inWindow(clockText.value, props.shop.punch_from, props.shop.punch_to)) return `Chỉ chấm công được ${windowText.value}.`;
    if (!geo.coords) return geo.status === 'error' ? 'Cần có vị trí GPS mới chấm công được.' : 'Đang lấy vị trí GPS…'; // lỗi GPS đã hiện ở khung đỏ phía trên
    if (!hasShop.value) return null;
    const w = where.value;
    if (w.place === 'unknown') return `Vị trí chưa đủ chính xác (sai số ${meters(geo.coords.accuracy)}). Ra chỗ thoáng hoặc bật Wi‑Fi, chờ vài giây.`;
    if (w.place === 'away' && !props.me.allow_away) return `Bạn đang cách cửa hàng ${meters(w.distance)}. Bạn chưa được cấp quyền công tác nên chỉ chấm công được tại cửa hàng.`;
    return null;
});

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
    // Hôm nay đã hiện ở khối trên nên không lặp lại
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

/* ---------- Xin sửa giờ một ngày ---------- */
const edit = ref({ open: false, date: '', records: [] });
function openEdit(date, records) {
    edit.value = { open: true, date, records: records.map(toRec) };
}

</script>

<template>
    <Head title="Chấm công" />
    <AppLayout title="Chấm công">
        <div class="cc-page" :class="{ 'has-pet': pet }">
            <section class="cc-hero app-panel" aria-labelledby="cc-now">
                <div class="cc-clock">
                    <p id="cc-now" class="cc-time" aria-live="off">{{ clockText }}:{{ secText }}</p>
                    <p class="cc-date">{{ longDate(today.date) }}</p>
                    <p class="cc-mode">
                        <i class="pi pi-clock" aria-hidden="true" /> {{ me.mode_label }}
                        <template v-if="me.mode !== 'shift'"> · giờ vào {{ me.start_time }}</template>
                    </p>
                    <p v-if="me.half_after" class="cc-half-note">Chấm công sau {{ me.half_after }} chỉ tính nửa công.</p>
                </div>

                <div class="cc-where" :class="`is-${geo.coords ? where.place : geo.status}`" role="status">
                    <template v-if="geo.status === 'locating' && !geo.coords">
                        <i class="pi pi-spin pi-spinner" aria-hidden="true" /> <span>Đang lấy vị trí…</span>
                    </template>
                    <template v-else-if="geo.coords">
                        <i :class="PLACE_ICON[where.place]" aria-hidden="true" />
                        <span>
                            {{ whereText }}<small v-if="geo.status === 'locating'"> · đang chính xác hơn…</small>
                            <small v-if="addressText" class="cc-where-addr"><i class="pi pi-map-marker" aria-hidden="true" /> {{ addressText }}</small>
                        </span>
                    </template>
                    <template v-else-if="geo.status === 'error'">
                        <i class="pi pi-exclamation-triangle" aria-hidden="true" /> <span>{{ geo.error }}</span>
                    </template>
                    <Button
                        v-if="geo.status !== 'locating'"
                        class="cc-where-btn"
                        icon="pi pi-refresh"
                        text
                        rounded
                        size="small"
                        aria-label="Lấy lại vị trí"
                        @click="refreshGeo"
                    />
                </div>
                <p v-if="!hasShop" class="cc-warn">
                    <i class="pi pi-info-circle" aria-hidden="true" /> Cửa hàng chưa cài vị trí nên lần chấm sẽ ghi là “Chưa rõ vị trí”.
                    <Link v-if="canSettings" :href="route('attendance.settings')">Cài vị trí</Link>
                </p>

                <button
                    type="button"
                    class="cc-big"
                    :class="`is-${action.kind}`"
                    :disabled="action.kind === 'done' || action.kind === 'pick' || submitting || !!block"
                    :aria-describedby="block && action.kind !== 'done' ? 'cc-block' : undefined"
                    @click="punch(action.kind, { shift_id: action.shiftId ?? null, record_id: action.recordId ?? null })"
                >
                    <i :class="submitting ? 'pi pi-spin pi-spinner' : action.icon" aria-hidden="true" />
                    <span class="cc-big-label">{{ action.label }}</span>
                    <small v-if="action.sub">{{ action.sub }}</small>
                </button>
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

                <div v-if="today.records.length" class="cc-today">
                    <h2 class="cc-h cc-h-row">
                        Hôm nay
                        <Button :label="canManage ? 'Sửa' : 'Xin sửa'" icon="pi pi-pencil" size="small" text class="cc-day-edit" @click="openEdit(today.date, today.records)" />
                    </h2>
                    <RecordLine v-for="r in today.records" :key="r.id" :record="r" />
                </div>
            </section>

            <PetCard v-if="pet" :pet="pet" />

            <section v-if="requests.length" class="app-panel cc-sec cc-reqs" aria-labelledby="cc-req-title">
                <h2 id="cc-req-title" class="cc-h"><i class="pi pi-inbox" aria-hidden="true" /> Yêu cầu sửa giờ của tôi</h2>
                <RequestItem v-for="q in requests" :key="q.id" :request="q" own />
            </section>

            <section class="cc-month app-panel" aria-labelledby="cc-month-title">
                <header class="cc-month-head">
                    <Button icon="pi pi-chevron-left" text rounded aria-label="Tháng trước" @click="goMonth(-1)" />
                    <h2 id="cc-month-title" class="cc-h">{{ monthLabel(month.value) }}</h2>
                    <Button icon="pi pi-chevron-right" text rounded aria-label="Tháng sau" :disabled="month.value >= month.current" @click="goMonth(1)" />
                    <Link :href="route('attendance.timesheet', { month: month.value })" class="cc-link"><i class="pi pi-table" aria-hidden="true" /> Bảng công</Link>
                </header>

                <dl class="cc-stats">
                    <div><dt>Ngày đi làm</dt><dd>{{ s.days ?? 0 }}</dd></div>
                    <div v-if="s.workdays"><dt>Công</dt><dd>{{ num(s.workdays) }}</dd></div>
                    <div v-if="s.minutes"><dt>Giờ làm</dt><dd>{{ duration(s.minutes) }}</dd></div>
                    <div><dt>Đi trễ</dt><dd>{{ s.late_count ?? 0 }} lần</dd></div>
                    <div><dt>Vắng</dt><dd :class="{ 'is-bad': s.absent }">{{ s.absent ?? 0 }} ngày</dd></div>
                    <div v-if="s.half_days"><dt>Nửa công</dt><dd>{{ s.half_days }} ngày</dd></div>
                    <div v-if="s.away_days"><dt>Công tác</dt><dd>{{ s.away_days }} ngày</dd></div>
                    <div v-if="s.missing_out"><dt>Quên chấm ra</dt><dd class="is-bad">{{ s.missing_out }}</dd></div>
                    <div v-if="s.rejected"><dt>Bị từ chối</dt><dd class="is-bad">{{ s.rejected }}</dd></div>
                </dl>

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
