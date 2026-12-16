<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import AppDialog from '@/Components/AppDialog.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import InstallAppSettings from '@/Components/InstallAppSettings.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { mapUrl, meters, num, useGeolocation } from './attendance';
import './attendance.css';

/** Cài đặt chấm công: vị trí cửa hàng + bán kính, kiểu chấm mặc định, ca làm việc, xem và thông báo, cài đặt riêng từng nhân viên. */
const props = defineProps({
    settings: { type: Object, required: true },
    shifts: { type: Array, default: () => [] },
    staff: { type: Array, default: () => [] },
    modes: { type: Array, default: () => [] },
    app: { type: Object, default: null },
});

const confirm = useConfirm();

const MODE_HELP = {
    daily: 'Bấm “Chấm công” một lần mỗi ngày là có 1 công. Đi trễ tính theo giờ vào.',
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
    allow_view_others: props.settings.allow_view_others,
    notify: props.settings.notify,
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
        allow_view_others: d.allow_view_others,
        notify: d.notify,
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
        { mode: row.mode, start_time: row.start_time || null, tracked: row.tracked },
        { preserveScroll: true, preserveState: true },
    );
}
const modeLabel = (v) => props.modes.find((m) => m.value === v)?.label ?? '';
</script>

<template>
    <Head title="Cài đặt chấm công" />
    <AppLayout title="Cài đặt chấm công">
        <div class="cc-page cc-settings">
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
                            <template #help>Dùng để tính đi trễ. Từng nhân viên có thể có giờ vào riêng ở bảng dưới cùng.</template>
                        </FieldLabel>
                        <TimeSelect v-model="form.start_time" inputId="st-start" :start="4" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!form.errors.start_time" />
                        <small v-if="form.errors.start_time" class="field-error">{{ form.errors.start_time }}</small>
                    </div>
                    <div class="field">
                        <FieldLabel for="st-grace">
                            Cho phép trễ (phút)
                            <template #help>Trễ không quá số phút này thì không tính là đi trễ. Áp dụng cả cho về sớm ở kiểu theo ca.</template>
                        </FieldLabel>
                        <InputNumber inputId="st-grace" v-model="form.grace_minutes" :min="0" :max="180" showButtons fluid :invalid="!!form.errors.grace_minutes" />
                        <small v-if="form.errors.grace_minutes" class="field-error">{{ form.errors.grace_minutes }}</small>
                    </div>
                </div>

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

                <div class="cc-sec-foot">
                    <Button type="submit" label="Lưu cài đặt" icon="pi pi-check" :loading="form.processing" />
                </div>
            </form>

            <section class="app-panel cc-sec" aria-labelledby="st-shifts">
                <div class="cc-sec-head">
                    <h2 id="st-shifts" class="cc-h"><i class="pi pi-calendar-clock" aria-hidden="true" /> Ca làm việc</h2>
                    <Button label="Thêm ca" icon="pi pi-plus" size="small" @click="openShift()" />
                </div>
                <p class="cc-muted">Dùng cho nhân viên chấm theo ca. Khi bấm Vào ca, app tự nhận ca theo giờ bấm.</p>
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

            <section v-if="app" class="app-panel cc-sec" aria-labelledby="st-app">
                <h2 id="st-app" class="cc-h"><i class="pi pi-mobile" aria-hidden="true" /> App Chấm công</h2>
                <p class="cc-muted">Nhân viên cài app này lên màn hình chính điện thoại: bấm vào là mở thẳng trang Chấm công, tự ghi nhớ đăng nhập. App chính vẫn dùng như cũ.</p>
                <InstallAppSettings :app="app" />
            </section>

            <section class="app-panel cc-sec" aria-labelledby="st-staff">
                <h2 id="st-staff" class="cc-h"><i class="pi pi-users" aria-hidden="true" /> Cài đặt riêng từng nhân viên</h2>
                <p class="cc-muted">Để “Chung” nếu không cần khác. Tắt “Theo dõi” với tài khoản không cần chấm công (ví dụ chủ cửa hàng). Thay đổi được lưu ngay.</p>
                <div class="cc-tablewrap">
                    <table class="cc-table cc-stafftable">
                        <thead>
                            <tr>
                                <th scope="col">Nhân viên</th>
                                <th scope="col">Kiểu chấm</th>
                                <th scope="col">Giờ vào riêng</th>
                                <th scope="col">Theo dõi</th>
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
                                    <label class="cc-track">
                                        <ToggleSwitch v-model="row.tracked" :aria-label="`Theo dõi chấm công của ${row.name}`" @update:modelValue="saveStaff(row)" />
                                        <span class="cc-track-l" aria-hidden="true">Theo dõi</span>
                                    </label>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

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
