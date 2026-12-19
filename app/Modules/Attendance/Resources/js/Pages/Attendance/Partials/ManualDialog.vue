<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import DateInput from '@/Components/DateInput.vue';

/** Quản lý thêm công cho nhân viên quên chấm (bắt buộc lý do). Kiểu chấm theo cài đặt hiện tại của nhân viên đó. */
const props = defineProps({
    staff: { type: Array, default: () => [] }, // [{ id, name, mode }]
    shifts: { type: Array, default: () => [] },
    date: { type: String, required: true },
    today: { type: String, required: true },
    userId: { type: Number, default: null },
});
const visible = defineModel('visible', { type: Boolean, default: false });

const form = useForm({ user_id: null, date: '', check_in: '', check_out: '', shift_id: null, place: 'office', reason: '' });
const PLACES = [
    { value: 'office', label: 'Tại cửa hàng' },
    { value: 'away', label: 'Công tác' },
];

watch(visible, (v) => {
    if (!v) return;
    form.reset();
    form.clearErrors();
    form.user_id = props.userId;
    form.date = props.date;
});

const mode = computed(() => props.staff.find((s) => s.id === form.user_id)?.mode ?? 'daily');
watch(
    () => form.shift_id,
    (id) => {
        const sh = props.shifts.find((s) => s.id === id);
        if (sh) {
            form.check_in = sh.start;
            form.check_out = sh.end;
        }
    },
);

function submit() {
    form.post(route('attendance.records.store'), { preserveScroll: true, onSuccess: () => (visible.value = false) });
}
</script>

<template>
    <AppDialog v-model:visible="visible" :focusFirst="false" header="Thêm công" :style="{ width: '30rem' }">
        <form class="cc-form" @submit.prevent="submit">
            <div class="field">
                <label for="md-user">Nhân viên<span class="app-req" aria-hidden="true">*</span></label>
                <Select id="md-user" v-model="form.user_id" :options="staff" optionLabel="name" optionValue="id" filter placeholder="Chọn nhân viên" fluid :invalid="!!form.errors.user_id" />
                <small v-if="form.errors.user_id" class="field-error">{{ form.errors.user_id }}</small>
            </div>
            <div class="field">
                <label for="md-date">Ngày<span class="app-req" aria-hidden="true">*</span></label>
                <DateInput v-model="form.date" inputId="md-date" :max="today" :invalid="!!form.errors.date" />
                <small v-if="form.errors.date" class="field-error">{{ form.errors.date }}</small>
            </div>
            <div v-if="mode === 'shift'" class="field">
                <label for="md-shift">Ca<span class="app-req" aria-hidden="true">*</span></label>
                <Select id="md-shift" v-model="form.shift_id" :options="shifts" optionLabel="name" optionValue="id" placeholder="Chọn ca" fluid :invalid="!!form.errors.shift_id" />
                <small v-if="form.errors.shift_id" class="field-error">{{ form.errors.shift_id }}</small>
            </div>
            <div class="cc-form-row">
                <div class="field">
                    <label for="md-in">Giờ vào<span class="app-req" aria-hidden="true">*</span></label>
                    <TimeSelect v-model="form.check_in" inputId="md-in" :start="5" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!form.errors.check_in" />
                    <small v-if="form.errors.check_in" class="field-error">{{ form.errors.check_in }}</small>
                </div>
                <div v-if="mode !== 'daily'" class="field">
                    <label for="md-out">Giờ ra</label>
                    <TimeSelect v-model="form.check_out" inputId="md-out" :start="5" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!form.errors.check_out" />
                    <small v-if="form.errors.check_out" class="field-error">{{ form.errors.check_out }}</small>
                </div>
            </div>
            <div class="field">
                <span class="cc-label" id="md-place-l">Nơi làm việc</span>
                <SelectButton v-model="form.place" :options="PLACES" optionLabel="label" optionValue="value" :allowEmpty="false" aria-labelledby="md-place-l" />
            </div>
            <div class="field">
                <label for="md-reason">Lý do<span class="app-req" aria-hidden="true">*</span></label>
                <Textarea id="md-reason" v-model="form.reason" rows="2" maxlength="250" autoResize fluid placeholder="Ví dụ: Quên mang điện thoại" :invalid="!!form.errors.reason" />
                <small v-if="form.errors.reason" class="field-error">{{ form.errors.reason }}</small>
            </div>
        </form>
        <template #footer>
            <div class="dialog-actions">
                <Button label="Hủy" severity="secondary" text @click="visible = false" />
                <Button label="Thêm công" icon="pi pi-plus" :loading="form.processing" @click="submit" />
            </div>
        </template>
    </AppDialog>
</template>
