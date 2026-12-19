<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import { formatYmd } from '@/utils/date';

/**
 * Sửa công một ngày (bấm vào ngày trên Bảng công, hoặc "Xin sửa" ở trang Chấm công).
 * Quản lý: lưu ngay (sửa lượt đã có / thêm công). Nhân viên: gửi yêu cầu, quản lý duyệt mới áp dụng.
 * `records`: các lượt của ngày đó [{ id, mode, shift_id, shift_name, in, out, rejected }].
 */
const props = defineProps({
    date: { type: String, default: '' },
    userId: { type: Number, default: null },
    userName: { type: String, default: '' },
    mode: { type: String, default: 'daily' }, // kiểu chấm hiện tại của nhân viên (dùng khi thêm lượt mới)
    records: { type: Array, default: () => [] },
    shifts: { type: Array, default: () => [] },
    asManager: { type: Boolean, default: false },
});
const visible = defineModel('visible', { type: Boolean, default: false });

const REASONS = ['Quên chấm công', 'Quên điện thoại', 'Điện thoại hết pin', 'Lỗi định vị', 'Chấm nhầm'];
const PLACES = [
    { value: 'office', label: 'Tại cửa hàng' },
    { value: 'away', label: 'Công tác' },
];
const NEW = 0;
const form = useForm({ record_id: NEW, check_in: '', check_out: '', shift_id: null, place: 'office', reason: '' });

const label = (r) =>
    `${r.shift_name ? `${r.shift_name}: ` : ''}${r.mode === 'daily' ? `chấm lúc ${r.in}` : `${r.in} → ${r.out ?? '…'}`}${r.rejected ? ' (bị từ chối)' : ''}`;

// Kiểu 1 lần/ngày: mỗi ngày một lượt, đã có thì chỉ sửa lượt đó
const canAddNew = computed(() => !props.records.length || (props.records[0].mode ?? props.mode) !== 'daily');
const options = computed(() => [
    ...props.records.map((r) => ({ value: r.id, label: label(r) })),
    ...(canAddNew.value && props.records.length ? [{ value: NEW, label: 'Thêm lượt mới (quên chấm)' }] : []),
]);
const current = computed(() => props.records.find((r) => r.id === form.record_id) ?? null);
const mode = computed(() => current.value?.mode ?? props.mode);
const shiftOptions = computed(() => props.shifts.filter((s) => s.is_active || s.id === form.shift_id));

function fill(rec) {
    form.check_in = rec?.in ?? '';
    form.check_out = rec?.out ?? '';
    form.shift_id = rec?.shift_id ?? null;
}

watch(visible, (v) => {
    if (!v) return;
    form.reset();
    form.clearErrors();
    const first = props.records.find((r) => !r.rejected) ?? props.records[0];
    form.record_id = first?.id ?? NEW;
    fill(first);
});
watch(
    () => form.record_id,
    (id, old) => {
        if (old === undefined || !visible.value) return;
        fill(props.records.find((r) => r.id === id));
    },
);
// Chọn ca khi thêm lượt mới: điền sẵn giờ của ca
watch(
    () => form.shift_id,
    (id) => {
        if (current.value) return;
        const sh = props.shifts.find((s) => s.id === id);
        if (sh) {
            form.check_in = sh.start;
            form.check_out = sh.end;
        }
    },
);

const title = computed(() => {
    const d = props.date ? formatYmd(props.date).slice(0, 5) : '';
    if (!props.asManager) return `Xin sửa công ngày ${d}`;
    return `${current.value ? 'Sửa giờ' : 'Thêm công'}: ${props.userName}, ${d}`;
});
const otherError = computed(() => form.errors.date || form.errors.record_id || form.errors.user_id || form.errors.request || '');

function pickReason(r) {
    form.reason = form.reason && !REASONS.includes(form.reason) ? `${r}. ${form.reason}` : r;
}

function submit() {
    const rec = current.value;
    const base = {
        check_in: form.check_in,
        check_out: mode.value === 'daily' ? null : form.check_out || null,
        shift_id: mode.value === 'shift' ? form.shift_id : null,
        reason: form.reason,
    };
    const opts = { preserveScroll: true, preserveState: true, onSuccess: () => (visible.value = false) };
    if (!props.asManager) {
        form.transform(() => ({ ...base, date: props.date, record_id: rec?.id ?? null })).post(route('attendance.requests.store'), opts);
    } else if (rec) {
        form.transform(() => base).put(route('attendance.records.update', rec.id), opts);
    } else {
        form.transform(() => ({ ...base, user_id: props.userId, date: props.date, place: form.place })).post(route('attendance.records.store'), opts);
    }
}
</script>

<template>
    <AppDialog v-model:visible="visible" :focusFirst="false" :header="title" :style="{ width: '28rem' }">
        <form class="cc-form" @submit.prevent="submit">
            <p v-if="!asManager" class="cc-dialog-text cc-muted">Chọn lại giờ và ghi lý do. Quản lý duyệt xong mới áp dụng, bạn sẽ nhận được thông báo.</p>
            <p v-if="otherError" class="field-error cc-form-err" role="alert">{{ otherError }}</p>

            <div v-if="options.length > 1" class="field">
                <label for="de-rec">Lượt cần sửa</label>
                <Select id="de-rec" v-model="form.record_id" :options="options" optionLabel="label" optionValue="value" fluid />
            </div>
            <p v-else-if="current" class="cc-de-now">Đang ghi: <strong>{{ label(current) }}</strong></p>
            <p v-else class="cc-de-now">Ngày này chưa có lượt chấm công: {{ asManager ? 'thêm công mới.' : 'xin thêm công.' }}</p>

            <div v-if="mode === 'shift'" class="field">
                <label for="de-shift">Ca<span class="app-req" aria-hidden="true">*</span></label>
                <Select id="de-shift" v-model="form.shift_id" :options="shiftOptions" optionLabel="name" optionValue="id" placeholder="Chọn ca" fluid :invalid="!!form.errors.shift_id" />
                <small v-if="form.errors.shift_id" class="field-error">{{ form.errors.shift_id }}</small>
            </div>
            <div class="cc-form-row">
                <div class="field">
                    <label for="de-in">{{ mode === 'daily' ? 'Giờ chấm công' : 'Giờ vào' }}<span class="app-req" aria-hidden="true">*</span></label>
                    <TimeSelect v-model="form.check_in" inputId="de-in" :start="5" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!form.errors.check_in" />
                    <small v-if="form.errors.check_in" class="field-error">{{ form.errors.check_in }}</small>
                </div>
                <div v-if="mode !== 'daily'" class="field">
                    <label for="de-out">Giờ ra</label>
                    <TimeSelect v-model="form.check_out" inputId="de-out" :start="5" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!form.errors.check_out" />
                    <small v-if="form.errors.check_out" class="field-error">{{ form.errors.check_out }}</small>
                </div>
            </div>
            <div v-if="asManager && !current" class="field">
                <span id="de-place-l" class="cc-label">Nơi làm việc</span>
                <SelectButton v-model="form.place" :options="PLACES" optionLabel="label" optionValue="value" :allowEmpty="false" aria-labelledby="de-place-l" />
            </div>
            <div class="field">
                <label for="de-reason">Lý do<span class="app-req" aria-hidden="true">*</span></label>
                <div class="cc-reasons" role="group" aria-label="Lý do thường gặp">
                    <button v-for="r in REASONS" :key="r" type="button" class="app-chip" :class="{ 'is-on': form.reason === r }" @click="pickReason(r)">{{ r }}</button>
                </div>
                <Textarea id="de-reason" v-model="form.reason" rows="2" maxlength="250" autoResize fluid placeholder="Ví dụ: Quên mang điện thoại, đến lúc 8 giờ" :invalid="!!form.errors.reason" />
                <small v-if="form.errors.reason" class="field-error">{{ form.errors.reason }}</small>
            </div>
        </form>
        <template #footer>
            <div class="dialog-actions">
                <Button label="Hủy" severity="secondary" text @click="visible = false" />
                <Button :label="asManager ? 'Lưu' : 'Gửi yêu cầu'" :icon="asManager ? 'pi pi-check' : 'pi pi-send'" :loading="form.processing" @click="submit" />
            </div>
        </template>
    </AppDialog>
</template>
