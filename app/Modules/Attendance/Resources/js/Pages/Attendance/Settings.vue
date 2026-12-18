<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import AppDialog from '@/Components/AppDialog.vue';
import DateInput from '@/Components/DateInput.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatYmd } from '@/utils/date';
import { postJson } from '@/utils/postJson';
import { mapUrl, meters, num, useGeolocation } from './attendance';
import './attendance.css';
import './pet/pet.css';

/**
 * Cài đặt chấm công: vị trí cửa hàng + bán kính, kiểu chấm mặc định, giờ trừ nửa công, ca làm việc,
 * ngày nghỉ (đóng cửa hằng tuần + ngày lễ), nguồn tra địa chỉ (OpenStreetMap / Google Maps), xem và thông báo, cài đặt riêng từng nhân viên.
 */
const props = defineProps({
    settings: { type: Object, required: true },
    shifts: { type: Array, default: () => [] },
    staff: { type: Array, default: () => [] },
    modes: { type: Array, default: () => [] },
    holidays: { type: Array, default: () => [] }, // [{ id, name, start, end, days }]
    thisYear: { type: Number, required: true },
    geocode: { type: Object, default: () => ({ source: 'osm', has_key: false, sources: [] }) }, // nguồn tra địa chỉ
    storeAddress: { type: String, default: '' },
});

const confirm = useConfirm();
const toast = useToast();

const MODE_HELP = {
    daily: 'Bấm “Chấm công” một lần mỗi ngày là có 1 công. Muộn tính theo giờ vào.',
    shift: 'Bấm Vào ca / Ra ca theo từng ca đã khai báo bên dưới. Mỗi ca có số công riêng (ví dụ 0,5).',
    hours: 'Bấm Vào ca / Ra ca, một ngày được nhiều lượt. Tính tổng giờ làm mỗi ngày.',
};

/* ---------- Cài đặt chung ---------- */
const coordText = (s) => (s.lat != null && s.lng != null ? `${s.lat}, ${s.lng}` : '');
const form = useForm({
    coords: coordText(props.settings),
    radius: props.settings.radius,
    mode: props.settings.mode,
    start_time: props.settings.start_time,
    grace_minutes: props.settings.grace_minutes,
    half_after: props.settings.half_after ?? '',
    punch_from: props.settings.punch_from ?? '',
    punch_to: props.settings.punch_to ?? '',
    allow_view_others: props.settings.allow_view_others,
    away_no_late: props.settings.away_no_late,
    notify: props.settings.notify,
    remind_before: props.settings.remind_before,
});

/** "10.7769, 106.7009" (dán từ Google Maps) -> {lat, lng}; trống -> null; sai -> false. */
function parseCoords(text) {
    const t = (text || '').trim();
    if (!t) return null;
    const m = t.match(/^\s*(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)\s*$/);
    if (!m) return false;
    const lat = Number(m[1]);
    const lng = Number(m[2]);
    return Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? { lat, lng } : false;
}
const parsed = computed(() => parseCoords(form.coords));
const coordError = computed(() => (parsed.value === false ? 'Nhập dạng “vĩ độ, kinh độ”, ví dụ 10.7769, 106.7009.' : form.errors.lat || form.errors.lng || ''));

const { geo, refresh: locate } = useGeolocation();
const locating = ref(false);
function useHere() {
    locating.value = true;
    locate();
}
watch(
    () => [geo.status, geo.coords],
    () => {
        if (!locating.value) return;
        if (geo.coords) form.coords = `${geo.coords.lat.toFixed(6)}, ${geo.coords.lng.toFixed(6)}`;
        if (geo.status !== 'locating') locating.value = false;
    },
    { deep: true },
);

function save() {
    if (parsed.value === false) return;
    form.transform((d) => ({
        lat: parsed.value ? parsed.value.lat : null,
        lng: parsed.value ? parsed.value.lng : null,
        radius: d.radius,
        mode: d.mode,
        start_time: d.start_time,
        grace_minutes: d.grace_minutes,
        half_after: d.half_after || null,
        punch_from: d.punch_from || null,
        punch_to: d.punch_to || null,
        allow_view_others: d.allow_view_others,
        away_no_late: d.away_no_late,
        notify: d.notify,
        remind_before: d.remind_before ?? 0,
    })).put(route('attendance.settings.update'), { preserveScroll: true });
}

/* ---------- Ca làm việc ---------- */
const shiftOpen = ref(false);
const editing = ref(null);
const shiftForm = useForm({ name: '', start_time: '08:00', end_time: '12:00', workday: 0.5, is_active: true });
function openShift(s = null) {
    editing.value = s;
    shiftForm.clearErrors();
    Object.assign(shiftForm, s ? { name: s.name, start_time: s.start, end_time: s.end, workday: s.workday, is_active: s.is_active } : { name: '', start_time: '08:00', end_time: '12:00', workday: 0.5, is_active: true });
    shiftOpen.value = true;
}
function saveShift() {
    const opts = { preserveScroll: true, onSuccess: () => (shiftOpen.value = false) };
    if (editing.value) shiftForm.put(route('attendance.settings.shifts.update', editing.value.id), opts);
    else shiftForm.post(route('attendance.settings.shifts.store'), opts);
}
function removeShift(s) {
    confirm.require({
        header: 'Xóa ca',
        message: `Xóa “${s.name}”? Các lượt đã chấm vẫn giữ tên và giờ của ca.`,
        acceptLabel: 'Xóa',
        rejectLabel: 'Hủy',
        acceptProps: { severity: 'danger' },
        rejectProps: { severity: 'secondary', text: true },
        accept: () => router.delete(route('attendance.settings.shifts.destroy', s.id), { preserveScroll: true }),
    });
}

/* ---------- Nhân viên ---------- */
const modeOptions = computed(() => [{ value: null, label: `Chung: ${modeLabel(props.settings.mode)}` }, ...props.modes]);
const rows = reactive(props.staff.map((s) => ({ ...s })));
watch(
    () => props.staff,
    (list) => rows.splice(0, rows.length, ...list.map((s) => ({ ...s }))),
);
function saveStaff(row) {
    router.put(
        route('attendance.settings.staff.update', row.id),
        {
            mode: row.mode,
            start_time: row.start_time || null,
            half_after: row.half_after || null,
            allow_away: row.allow_away,
            start_date: row.start_date || null,
            tracked: row.tracked,
        },
        { preserveScroll: true, preserveState: true, onError: (e) => toast.add({ severity: 'error', summary: Object.values(e)[0], life: 6000 }) },
    );
}
const modeLabel = (v) => props.modes.find((m) => m.value === v)?.label ?? '';
// Giờ trừ nửa công chỉ dùng cho kiểu 1 lần/ngày
const usesDaily = computed(() => form.mode === 'daily' || rows.some((r) => r.mode === 'daily'));
const staffDaily = (row) => (row.mode ?? props.settings.mode) === 'daily';

/* ---------- Ngày nghỉ ---------- */
const WEEKDAYS = [
    { value: 1, label: 'T2' },
    { value: 2, label: 'T3' },
    { value: 3, label: 'T4' },
    { value: 4, label: 'T5' },
    { value: 5, label: 'T6' },
    { value: 6, label: 'T7' },
    { value: 7, label: 'CN' },
];
const closed = ref([...(props.settings.closed_weekdays ?? [])]);
watch(
    () => props.settings.closed_weekdays,
    (v) => (closed.value = [...(v ?? [])]),
);
function toggleWeekday(d) {
    const next = closed.value.includes(d) ? closed.value.filter((x) => x !== d) : [...closed.value, d].sort();
    closed.value = next;
    router.put(route('attendance.settings.closed'), { closed_weekdays: next }, { preserveScroll: true, preserveState: true });
}

const year = ref(props.thisYear);
const yearHolidays = computed(() => props.holidays.filter((h) => h.start.slice(0, 4) === String(year.value) || h.end.slice(0, 4) === String(year.value)));
const rangeText = (h) => (h.days > 1 ? `${formatYmd(h.start).slice(0, 5)} – ${formatYmd(h.end).slice(0, 5)} (${h.days} ngày)` : formatYmd(h.start).slice(0, 5));
const filling = ref(false);
function fillYear() {
    filling.value = true;
    router.post(route('attendance.settings.holidays.fill'), { year: year.value }, { preserveScroll: true, preserveState: true, onFinish: () => (filling.value = false) });
}
const holOpen = ref(false);
const holEditing = ref(null);
const holForm = useForm({ name: '', start_date: '', end_date: '' });
function openHoliday(h = null) {
    holEditing.value = h;
    holForm.clearErrors();
    Object.assign(holForm, h ? { name: h.name, start_date: h.start, end_date: h.end } : { name: '', start_date: '', end_date: '' });
    holOpen.value = true;
}
function saveHoliday() {
    const opts = { preserveScroll: true, preserveState: true, onSuccess: () => (holOpen.value = false) };
    holForm.transform((d) => ({ ...d, end_date: d.end_date || null }));
    if (holEditing.value) holForm.put(route('attendance.settings.holidays.update', holEditing.value.id), opts);
    else holForm.post(route('attendance.settings.holidays.store'), opts);
}
function removeHoliday(h) {
    confirm.require({
        header: 'Xóa ngày nghỉ',
        message: `Xóa “${h.name}” (${rangeText(h)})? Những ngày này sẽ tính vắng nếu nhân viên không chấm công.`,
        acceptLabel: 'Xóa',
        rejectLabel: 'Hủy',
        acceptProps: { severity: 'danger' },
        rejectProps: { severity: 'secondary', text: true },
        accept: () => router.delete(route('attendance.settings.holidays.destroy', h.id), { preserveScroll: true, preserveState: true }),
    });
}

/* ---------- Địa chỉ: OpenStreetMap / Google Maps ---------- */
const geoSource = ref(props.geocode.source);
watch(
    () => props.geocode.source,
    (v) => (geoSource.value = v),
);
function saveSource(source) {
    geoTest.value = { busy: false, ok: null, message: '' };
    router.put(route('attendance.settings.geocode.source'), { source }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => (geoSource.value = props.geocode.source),
    });
}
const geoKey = ref('');
const geoTest = ref({ busy: false, ok: null, message: '' });
const canTest = computed(() => geoSource.value === 'osm' || (geoSource.value === 'google' && (!!geoKey.value || props.geocode.has_key)));
function saveKey() {
    router.put(route('attendance.settings.geocode'), { key: geoKey.value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (geoKey.value = ''),
        onError: (e) => (geoTest.value = { busy: false, ok: false, message: e.key ?? Object.values(e)[0] }),
    });
}
async function testKey() {
    const at = parsed.value || (props.settings.lat != null ? { lat: props.settings.lat, lng: props.settings.lng } : null);
    if (!at) {
        geoTest.value = { busy: false, ok: false, message: 'Cần tọa độ cửa hàng để thử. Nhập vị trí cửa hàng ở trên trước.' };
        return;
    }
    geoTest.value = { busy: true, ok: null, message: '' };
    const res = await postJson(route('attendance.settings.geocode.test'), {
        lat: at.lat,
        lng: at.lng,
        source: geoSource.value,
        key: geoSource.value === 'google' ? geoKey.value || null : null,
    });
    geoTest.value = { busy: false, ok: !!res.ok, message: res.message ?? Object.values(res.errors ?? {})[0] ?? '' };
}
function removeKey() {
    confirm.require({
        header: 'Xóa mã Google Maps',
        message: 'Chọn Google Maps mà không có mã thì chấm công chỉ ghi khoảng cách. Các địa chỉ đã ghi vẫn giữ.',
        acceptLabel: 'Xóa mã',
        rejectLabel: 'Hủy',
        acceptProps: { severity: 'danger' },
        rejectProps: { severity: 'secondary', text: true },
        accept: () => router.delete(route('attendance.settings.geocode.destroy'), { preserveScroll: true, preserveState: true }),
    });
}
</script>

<template>
    <Head title="Cài đặt chấm công" />
    <AppLayout title="Cài đặt chấm công">
        <div class="cc-page cc-settings">
            <Link :href="route('attendance.settings.pet')" class="app-panel cc-sec cc-pet-link">
                <i class="pi pi-heart" aria-hidden="true" />
                <span>
                    <strong>Game nuôi thú và cây may mắn</strong>
                    <small>Chọn linh vật mỗi tháng, độ khó, ngày vắng được miễn, cây may mắn cả năm.</small>
                </span>
                <i class="pi pi-chevron-right" aria-hidden="true" />
            </Link>
            <div class="cc-col">
                <form class="app-panel cc-sec" @submit.prevent="save">
                    <h2 class="cc-h"><i class="pi pi-map-marker" aria-hidden="true" /> Vị trí cửa hàng</h2>
                    <div class="field">
                        <FieldLabel for="st-coords">
                            Tọa độ
                            <template #help>
                                Đứng tại cửa hàng rồi bấm “Dùng vị trí hiện tại”, hoặc mở Google Maps, nhấn giữ vào cửa hàng, chép dòng số dạng “10.7769, 106.7009” rồi dán vào đây.
                                Để trống thì mọi lần chấm ghi là “Chưa rõ vị trí”.
                            </template>
                        </FieldLabel>
                        <div class="cc-coords">
                            <InputText id="st-coords" v-model="form.coords" placeholder="10.7769, 106.7009" inputmode="decimal" data-nocap fluid :invalid="!!coordError" />
                            <Button type="button" :label="locating ? 'Đang lấy…' : 'Dùng vị trí hiện tại'" icon="pi pi-compass" outlined :loading="locating" @click="useHere" />
                        </div>
                        <small v-if="coordError" class="field-error">{{ coordError }}</small>
                        <small v-else-if="geo.status === 'error' && geo.error" class="field-error">{{ geo.error }}</small>
                        <small v-else-if="locating && geo.coords" class="cc-muted">Sai số hiện tại {{ meters(geo.coords.accuracy) }}, đang chờ chính xác hơn…</small>
                        <a v-if="parsed" :href="mapUrl(parsed.lat, parsed.lng)" target="_blank" rel="noopener" class="cc-map"><i class="pi pi-map" aria-hidden="true" /> Xem trên bản đồ</a>
                    </div>
                    <div class="field cc-narrow">
                        <FieldLabel for="st-radius">
                            Bán kính (mét)<span class="app-req" aria-hidden="true">*</span>
                            <template #help>Chấm công trong bán kính này được tính là tại cửa hàng. GPS trong nhà thường sai 20–50 m, nên để 100–150 m.</template>
                        </FieldLabel>
                        <InputNumber inputId="st-radius" v-model="form.radius" :min="20" :max="5000" :step="10" showButtons fluid :invalid="!!form.errors.radius" />
                        <small v-if="form.errors.radius" class="field-error">{{ form.errors.radius }}</small>
                    </div>

                    <h2 class="cc-h"><i class="pi pi-clock" aria-hidden="true" /> Kiểu chấm công mặc định</h2>
                    <div class="cc-modes" role="radiogroup" aria-label="Kiểu chấm công mặc định">
                        <label v-for="m in modes" :key="m.value" class="cc-mode-opt" :class="{ 'is-active': form.mode === m.value }">
                            <input v-model="form.mode" type="radio" name="mode" :value="m.value" />
                            <strong>{{ m.label }}</strong>
                            <small>{{ MODE_HELP[m.value] }}</small>
                        </label>
                    </div>
                    <div class="cc-form-row">
                        <div v-if="form.mode !== 'shift'" class="field">
                            <FieldLabel for="st-start">
                                Giờ vào<span class="app-req" aria-hidden="true">*</span>
                                <template #help>Dùng để tính đi muộn. Từng nhân viên có thể có giờ vào riêng ở bảng dưới cùng.</template>
                            </FieldLabel>
                            <TimeSelect v-model="form.start_time" inputId="st-start" :start="4" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!form.errors.start_time" />
                            <small v-if="form.errors.start_time" class="field-error">{{ form.errors.start_time }}</small>
                        </div>
                        <div class="field">
                            <FieldLabel for="st-grace">
                                Cho phép trễ (phút)
                                <template #help>Trễ không quá số phút này thì không tính là muộn. Áp dụng cả cho về sớm ở kiểu theo ca.</template>
                            </FieldLabel>
                            <InputNumber inputId="st-grace" v-model="form.grace_minutes" :min="0" :max="180" showButtons fluid :invalid="!!form.errors.grace_minutes" />
                            <small v-if="form.errors.grace_minutes" class="field-error">{{ form.errors.grace_minutes }}</small>
                        </div>
                        <div v-if="usesDaily" class="field">
                            <FieldLabel for="st-half">
                                Giờ trừ nửa công
                                <template #help>
                                    Chỉ cho kiểu Chấm 1 lần/ngày: chấm công sau giờ này chỉ được tính 0,5 công. Ví dụ để 12:00 thì ai chấm lúc 12:05 được nửa công.
                                    Để trống nếu không trừ. Từng nhân viên có thể đặt giờ riêng ở bảng dưới cùng.
                                </template>
                            </FieldLabel>
                            <TimeSelect v-model="form.half_after" inputId="st-half" :start="6" :end="23" :step="15" placeholder="Không trừ" :invalid="!!form.errors.half_after" />
                            <small v-if="form.errors.half_after" class="field-error">{{ form.errors.half_after }}</small>
                        </div>
                    </div>
                    <div class="cc-form-row">
                        <div class="field">
                            <FieldLabel for="st-pfrom">
                                Cho chấm công từ
                                <template #help>
                                    Ngoài khoảng giờ này nhân viên không bấm chấm công được (cả vào và ra). Để trống cả hai ô nếu không giới hạn.
                                    Nhân viên vẫn gửi được yêu cầu sửa giờ.
                                </template>
                            </FieldLabel>
                            <TimeSelect v-model="form.punch_from" inputId="st-pfrom" :start="0" :end="23" :step="15" placeholder="Không đặt" :invalid="!!form.errors.punch_from" />
                            <small v-if="form.errors.punch_from" class="field-error">{{ form.errors.punch_from }}</small>
                        </div>
                        <div class="field">
                            <label for="st-pto">Đến</label>
                            <TimeSelect v-model="form.punch_to" inputId="st-pto" :start="0" :end="23" :step="15" placeholder="Không đặt" :invalid="!!form.errors.punch_to" />
                            <small v-if="form.errors.punch_to" class="field-error">{{ form.errors.punch_to }}</small>
                        </div>
                    </div>

                    <label class="cc-switch">
                        <ToggleSwitch v-model="form.away_no_late" inputId="st-away-late" />
                        <span>
                            <strong>Công tác không tính muộn</strong>
                            <small>Đi công tác mà chấm công quá giờ cũng không bị tính đi muộn, về sớm. Đổi cài đặt này thì các tháng chưa chốt công được tính lại.</small>
                        </span>
                    </label>

                    <h2 class="cc-h"><i class="pi pi-bell" aria-hidden="true" /> Xem và thông báo</h2>
                    <label class="cc-switch">
                        <ToggleSwitch v-model="form.allow_view_others" inputId="st-others" />
                        <span>
                            <strong>Cho phép nhân viên xem chấm công của nhau</strong>
                            <small>Nhân viên xem được trang Theo ngày và Bảng công (không sửa được) và cũng nhận thông báo khi có người chấm công.</small>
                        </span>
                    </label>
                    <label class="cc-switch">
                        <ToggleSwitch v-model="form.notify" inputId="st-notify" />
                        <span>
                            <strong>Thông báo khi có người chấm công</strong>
                            <small>Gửi tới người có quyền xem chấm công (chuông trên thanh trên và thông báo đẩy trên máy đã bật).</small>
                        </span>
                    </label>
                    <div class="field cc-remind">
                        <FieldLabel for="st-remind">
                            Nhắc chấm công trước giờ vào (phút)
                            <template #help>
                                Chỉ nhắc người chưa chấm công hôm nay, mỗi ngày một lần, cho kiểu Chấm 1 lần/ngày; ngày cửa hàng nghỉ thì không nhắc.
                                Để 0 nếu không nhắc. Muốn nhắc đúng giờ, hosting cần bật Cron Jobs (hướng dẫn ở Cài đặt &gt; Thông báo).
                            </template>
                        </FieldLabel>
                        <InputNumber inputId="st-remind" v-model="form.remind_before" :min="0" :max="120" :step="5" showButtons fluid :invalid="!!form.errors.remind_before" />
                        <small v-if="form.errors.remind_before" class="field-error">{{ form.errors.remind_before }}</small>
                    </div>

                    <div class="cc-sec-foot">
                        <Button type="submit" label="Lưu cài đặt" icon="pi pi-check" :loading="form.processing" />
                    </div>
                </form>
            </div>

            <div class="cc-col">
                <section class="app-panel cc-sec" aria-labelledby="st-shifts">
                    <div class="cc-sec-head">
                        <h2 id="st-shifts" class="cc-h"><i class="pi pi-calendar-clock" aria-hidden="true" /> Ca làm việc</h2>
                        <Button label="Thêm ca" icon="pi pi-plus" size="small" @click="openShift()" />
                    </div>
                    <p class="app-desc">Dùng cho nhân viên chấm theo ca. Khi bấm Vào ca, app tự nhận ca theo giờ bấm.</p>
                    <p v-if="!shifts.length" class="cc-empty">Chưa có ca nào.</p>
                    <ul v-else class="cc-shiftlist">
                        <li v-for="s in shifts" :key="s.id">
                            <div>
                                <strong>{{ s.name }}</strong> <Tag v-if="!s.is_active" value="Ngừng dùng" severity="secondary" />
                                <small>{{ s.start }} – {{ s.end }} · {{ num(s.workday) }} công</small>
                            </div>
                            <Button icon="pi pi-pencil" text rounded severity="secondary" :aria-label="`Sửa ${s.name}`" @click="openShift(s)" />
                            <Button icon="pi pi-trash" text rounded severity="danger" :aria-label="`Xóa ${s.name}`" @click="removeShift(s)" />
                        </li>
                    </ul>
                </section>

                <section class="app-panel cc-sec" aria-labelledby="st-off">
                    <h2 id="st-off" class="cc-h"><i class="pi pi-calendar-times" aria-hidden="true" /> Ngày nghỉ của cửa hàng</h2>
                    <p class="app-desc">Những ngày này không chấm công thì không tính là vắng. Ai vẫn đi làm thì vẫn được tính công như thường.</p>
                    <div class="field">
                        <span id="st-week-l" class="cc-label">Đóng cửa hằng tuần (bấm để chọn, lưu ngay)</span>
                        <div class="app-chips cc-weekdays" role="group" aria-labelledby="st-week-l">
                            <button
                                v-for="d in WEEKDAYS"
                                :key="d.value"
                                type="button"
                                class="app-chip"
                                :class="{ 'is-on': closed.includes(d.value) }"
                                :aria-pressed="closed.includes(d.value)"
                                @click="toggleWeekday(d.value)"
                            >
                                {{ d.label }}
                            </button>
                        </div>
                    </div>

                    <div class="cc-sec-head cc-hol-head">
                        <h3 class="cc-h3">Ngày lễ</h3>
                        <div class="cc-yearnav">
                            <Button icon="pi pi-chevron-left" text rounded size="small" aria-label="Năm trước" :disabled="year <= thisYear - 1" @click="year--" />
                            <strong>{{ year }}</strong>
                            <Button icon="pi pi-chevron-right" text rounded size="small" aria-label="Năm sau" :disabled="year >= thisYear + 2" @click="year++" />
                        </div>
                    </div>
                    <p v-if="!yearHolidays.length" class="cc-empty">Chưa có ngày lễ nào năm {{ year }}.</p>
                    <ul v-else class="cc-shiftlist">
                        <li v-for="h in yearHolidays" :key="h.id">
                            <div>
                                <strong>{{ h.name }}</strong>
                                <small>{{ rangeText(h) }}</small>
                            </div>
                            <Button icon="pi pi-pencil" text rounded severity="secondary" :aria-label="`Sửa ${h.name}`" @click="openHoliday(h)" />
                            <Button icon="pi pi-trash" text rounded severity="danger" :aria-label="`Xóa ${h.name}`" @click="removeHoliday(h)" />
                        </li>
                    </ul>
                    <div class="cc-btnrow">
                        <Button :label="`Điền ngày lễ Việt Nam ${year}`" icon="pi pi-calendar-plus" outlined :loading="filling" @click="fillYear" />
                        <Button label="Thêm ngày nghỉ" icon="pi pi-plus" @click="openHoliday()" />
                    </div>
                    <p class="cc-muted cc-note">Điền sẵn theo luật (Tết Nguyên đán 5 ngày tính từ 30 Tết, Quốc khánh 2 ngày). Nhà nước có thể hoán đổi ngày nghỉ: bấm biểu tượng bút để sửa cho đúng.</p>
                </section>

                <section class="app-panel cc-sec" aria-labelledby="st-geo">
                    <h2 id="st-geo" class="cc-h"><i class="pi pi-map" aria-hidden="true" /> Địa chỉ nơi chấm công</h2>
                    <p class="app-desc">
                        Mỗi lần chấm công (tại cửa hàng hay đi công tác) đều ghi địa chỉ nơi đứng, tra theo nguồn dưới đây.
                        Không tra được thì chấm tại cửa hàng hiện địa chỉ cửa hàng<template v-if="storeAddress"> “{{ storeAddress }}”</template>.
                    </p>
                    <div class="field">
                        <FieldLabel for="st-geo-src">
                            Nguồn tra địa chỉ
                            <template #help>
                                OpenStreetMap: miễn phí, không cần mã. Mỗi lần tra mất 1–8 giây, chạy sau khi chấm xong nên nhân viên không phải chờ.
                                Google Maps: địa chỉ có số nhà chính xác hơn, nhưng cần mã API và gắn thẻ thanh toán.
                                Tắt: chỉ ghi khoảng cách và vị trí trên bản đồ.
                            </template>
                        </FieldLabel>
                        <Select
                            v-model="geoSource"
                            inputId="st-geo-src"
                            ariaLabel="Nguồn tra địa chỉ"
                            :options="geocode.sources"
                            optionLabel="label"
                            optionValue="value"
                            class="cc-geo-src"
                            @change="saveSource($event.value)"
                        />
                    </div>
                    <p v-if="geoSource === 'osm'" class="cc-muted cc-note">
                        Sau khi đưa app lên hosting, bấm “Thử tra địa chỉ” một lần để chắc mạng của hosting gọi được OpenStreetMap.
                    </p>
                    <!-- Ghi nguồn: điều kiện dùng miễn phí OpenStreetMap; chỉ để ở trang cài đặt này -->
                    <p v-if="geoSource === 'osm'" class="cc-credit">Dữ liệu địa chỉ © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a></p>
                    <template v-if="geoSource === 'google'">
                        <p class="cc-geo-state">
                            <Tag v-if="geocode.has_key" severity="success" value="Đã cài mã Google Maps" icon="pi pi-check" />
                            <Tag v-else severity="secondary" value="Chưa có mã: chấm ở ngoài chỉ ghi khoảng cách" />
                        </p>
                        <div class="field">
                            <FieldLabel for="st-gkey">
                                Mã API Google Maps
                                <template #help>
                                    1. Vào console.cloud.google.com, đăng nhập Gmail, tạo dự án mới.
                                    2. Mục “APIs &amp; Services” → “Library”, tìm và bật “Geocoding API”.
                                    3. Gắn thẻ thanh toán cho dự án (Google miễn phí 10.000 lượt/tháng; cửa hàng nhỏ thường không mất tiền).
                                    4. Mục “Credentials” → “Create credentials” → “API key”, chép mã (bắt đầu bằng AIza) dán vào đây.
                                    Nên giới hạn mã chỉ dùng cho Geocoding API. Mã được lưu mã hóa, không hiện lại.
                                </template>
                            </FieldLabel>
                            <div class="cc-coords">
                                <InputText
                                    id="st-gkey"
                                    v-model="geoKey"
                                    type="password"
                                    autocomplete="off"
                                    data-nocap
                                    :placeholder="geocode.has_key ? 'Đã lưu. Dán mã mới để thay' : 'AIza…'"
                                    fluid
                                />
                                <Button type="button" label="Lưu mã" icon="pi pi-check" :disabled="!geoKey" @click="saveKey" />
                            </div>
                        </div>
                    </template>
                    <div v-if="geoSource !== 'off'" class="cc-btnrow">
                        <Button label="Thử tra địa chỉ" icon="pi pi-search" outlined :loading="geoTest.busy" :disabled="!canTest" @click="testKey" />
                        <Button v-if="geoSource === 'google' && geocode.has_key" label="Xóa mã" icon="pi pi-trash" text severity="danger" @click="removeKey" />
                    </div>
                    <p v-if="geoTest.message" :class="geoTest.ok ? 'cc-ok' : 'field-error'" role="status">{{ geoTest.message }}</p>
                </section>
            </div>
            <section class="app-panel cc-sec" aria-labelledby="st-staff">
                <h2 id="st-staff" class="cc-h"><i class="pi pi-users" aria-hidden="true" /> Cài đặt riêng từng nhân viên</h2>
                <p class="app-desc">
                    Để “Chung” nếu không cần khác. Thay đổi được lưu ngay.
                    <strong>Được đi công tác</strong>: chấm công ngoài cửa hàng được ghi là công tác; không bật thì chỉ chấm được tại cửa hàng.
                    <strong>Cần chấm công</strong>: tắt với người không phải chấm công (ví dụ giám đốc), họ không hiện ở Bảng công, không tính vắng, vẫn xem được.
                </p>
                <div class="cc-tablewrap cc-staffwrap">
                    <table class="cc-table cc-stafftable">
                        <thead>
                            <tr>
                                <th scope="col">Nhân viên</th>
                                <th scope="col">Kiểu chấm</th>
                                <th scope="col">Giờ vào riêng</th>
                                <th scope="col">Giờ trừ nửa công riêng</th>
                                <th scope="col">Ngày bắt đầu làm</th>
                                <th scope="col">Được đi công tác</th>
                                <th scope="col">Cần chấm công</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.id" :class="{ 'is-off': !row.tracked }">
                                <th scope="row">
                                    <span class="cc-namecell"><UserAvatar :name="row.name" :url="row.avatar_url" /> {{ row.name }}</span>
                                </th>
                                <td>
                                    <span class="cc-m-label" aria-hidden="true">Kiểu chấm</span>
                                    <Select
                                        v-model="row.mode"
                                        :options="modeOptions"
                                        optionLabel="label"
                                        optionValue="value"
                                        :aria-label="`Kiểu chấm của ${row.name}`"
                                        :placeholder="`Chung: ${modeLabel(settings.mode)}`"
                                        class="cc-staff-select"
                                        @change="saveStaff(row)"
                                    />
                                </td>
                                <td>
                                    <span class="cc-m-label" aria-hidden="true">Giờ vào riêng</span>
                                    <div class="cc-staff-time">
                                        <TimeSelect
                                            v-model="row.start_time"
                                            :start="4"
                                            :end="23"
                                            :step="5"
                                            :placeholder="`Chung: ${settings.start_time}`"
                                            @update:modelValue="saveStaff(row)"
                                        />
                                        <Button v-if="row.start_time" icon="pi pi-times" text rounded size="small" severity="secondary" :aria-label="`Bỏ giờ vào riêng của ${row.name}`" @click="(row.start_time = null), saveStaff(row)" />
                                    </div>
                                </td>
                                <td>
                                    <span class="cc-m-label" aria-hidden="true">Giờ trừ nửa công riêng</span>
                                    <div v-if="staffDaily(row)" class="cc-staff-time">
                                        <TimeSelect
                                            v-model="row.half_after"
                                            :start="6"
                                            :end="23"
                                            :step="15"
                                            :placeholder="settings.half_after ? `Chung: ${settings.half_after}` : 'Chung: không trừ'"
                                            @update:modelValue="saveStaff(row)"
                                        />
                                        <Button v-if="row.half_after" icon="pi pi-times" text rounded size="small" severity="secondary" :aria-label="`Bỏ giờ trừ công riêng của ${row.name}`" @click="(row.half_after = null), saveStaff(row)" />
                                    </div>
                                    <span v-else class="cc-muted">Chỉ cho kiểu 1 lần/ngày</span>
                                </td>
                                <td>
                                    <span class="cc-m-label" aria-hidden="true">Ngày bắt đầu làm (trước ngày này không tính vắng)</span>
                                    <DateInput
                                        v-model="row.start_date"
                                        :inputId="`st-sd-${row.id}`"
                                        :ariaLabel="`Ngày bắt đầu làm của ${row.name}`"
                                        placeholder="Tính vắng từ ngày 1"
                                        showClear
                                        @update:modelValue="saveStaff(row)"
                                    />
                                </td>
                                <td>
                                    <label class="cc-track">
                                        <ToggleSwitch v-model="row.allow_away" :aria-label="`${row.name} được đi công tác`" @update:modelValue="saveStaff(row)" />
                                        <span class="cc-track-l" aria-hidden="true">Được đi công tác</span>
                                    </label>
                                </td>
                                <td>
                                    <label class="cc-track">
                                        <ToggleSwitch v-model="row.tracked" :aria-label="`${row.name} cần chấm công`" @update:modelValue="saveStaff(row)" />
                                        <span class="cc-track-l" aria-hidden="true">Cần chấm công</span>
                                    </label>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <AppDialog v-model:visible="holOpen" :header="holEditing ? 'Sửa ngày nghỉ' : 'Thêm ngày nghỉ'" :style="{ width: '26rem' }">
            <form class="cc-form" @submit.prevent="saveHoliday">
                <div class="field">
                    <label for="hl-name">Tên<span class="app-req" aria-hidden="true">*</span></label>
                    <InputText id="hl-name" v-model="holForm.name" maxlength="100" placeholder="Ví dụ: Nghỉ bù Quốc khánh" fluid :invalid="!!holForm.errors.name" />
                    <small v-if="holForm.errors.name" class="field-error">{{ holForm.errors.name }}</small>
                </div>
                <div class="cc-form-row">
                    <div class="field">
                        <label for="hl-start">Từ ngày<span class="app-req" aria-hidden="true">*</span></label>
                        <DateInput v-model="holForm.start_date" inputId="hl-start" :invalid="!!holForm.errors.start_date" />
                        <small v-if="holForm.errors.start_date" class="field-error">{{ holForm.errors.start_date }}</small>
                    </div>
                    <div class="field">
                        <FieldLabel for="hl-end">
                            Đến ngày
                            <template #help>Để trống nếu chỉ nghỉ một ngày.</template>
                        </FieldLabel>
                        <DateInput v-model="holForm.end_date" inputId="hl-end" :min="holForm.start_date || null" showClear :invalid="!!holForm.errors.end_date" />
                        <small v-if="holForm.errors.end_date" class="field-error">{{ holForm.errors.end_date }}</small>
                    </div>
                </div>
            </form>
            <template #footer>
                <div class="dialog-actions">
                    <Button label="Hủy" severity="secondary" text @click="holOpen = false" />
                    <Button label="Lưu" icon="pi pi-check" :loading="holForm.processing" @click="saveHoliday" />
                </div>
            </template>
        </AppDialog>

        <AppDialog v-model:visible="shiftOpen" :header="editing ? 'Sửa ca' : 'Thêm ca'" :style="{ width: '26rem' }">
            <form class="cc-form" @submit.prevent="saveShift">
                <div class="field">
                    <label for="sh-name">Tên ca<span class="app-req" aria-hidden="true">*</span></label>
                    <InputText id="sh-name" v-model="shiftForm.name" maxlength="50" placeholder="Ca sáng" fluid :invalid="!!shiftForm.errors.name" />
                    <small v-if="shiftForm.errors.name" class="field-error">{{ shiftForm.errors.name }}</small>
                </div>
                <div class="cc-form-row">
                    <div class="field">
                        <label for="sh-start">Bắt đầu<span class="app-req" aria-hidden="true">*</span></label>
                        <TimeSelect v-model="shiftForm.start_time" inputId="sh-start" :start="0" :end="23" :step="15" placeholder="Chọn giờ" :invalid="!!shiftForm.errors.start_time" />
                        <small v-if="shiftForm.errors.start_time" class="field-error">{{ shiftForm.errors.start_time }}</small>
                    </div>
                    <div class="field">
                        <label for="sh-end">Kết thúc<span class="app-req" aria-hidden="true">*</span></label>
                        <TimeSelect v-model="shiftForm.end_time" inputId="sh-end" :start="0" :end="23" :step="15" placeholder="Chọn giờ" :invalid="!!shiftForm.errors.end_time" />
                        <small v-if="shiftForm.errors.end_time" class="field-error">{{ shiftForm.errors.end_time }}</small>
                    </div>
                </div>
                <div class="field">
                    <FieldLabel for="sh-workday">
                        Số công<span class="app-req" aria-hidden="true">*</span>
                        <template #help>Ca nửa ngày thường là 0,5 công; ca cả ngày là 1 công.</template>
                    </FieldLabel>
                    <InputNumber inputId="sh-workday" v-model="shiftForm.workday" :min="0.05" :max="3" :step="0.5" :minFractionDigits="0" :maxFractionDigits="2" locale="vi-VN" showButtons fluid :invalid="!!shiftForm.errors.workday" />
                    <small v-if="shiftForm.errors.workday" class="field-error">{{ shiftForm.errors.workday }}</small>
                </div>
                <label class="cc-switch">
                    <ToggleSwitch v-model="shiftForm.is_active" inputId="sh-active" />
                    <span><strong>Đang dùng</strong></span>
                </label>
            </form>
            <template #footer>
                <div class="dialog-actions">
                    <Button label="Hủy" severity="secondary" text @click="shiftOpen = false" />
                    <Button label="Lưu" icon="pi pi-check" :loading="shiftForm.processing" @click="saveShift" />
                </div>
            </template>
        </AppDialog>
    </AppLayout>
</template>
