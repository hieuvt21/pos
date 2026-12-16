<script setup>
import Button from 'primevue/button';
import InputGroup from 'primevue/inputgroup';
import InputNumber from 'primevue/inputnumber';
import { VALIDITY_MAX } from '@/utils/validity';

/**
 * Ô nhập thời hạn: một ô số và hai nút Tháng / Ngày gắn liền (giống ô định mức ₫ / %).
 *   <DurationInput v-model="form.validity_qty" v-model:unit="form.validity_unit" inputId="pk-validity" placeholder="Không hạn" />
 * v-model cập nhật ngay khi gõ (để tính trước ngày hết hạn). Đổi đơn vị giữ nguyên con số đã nhập.
 * Số tối đa theo đơn vị: mặc định 120 tháng / 3650 ngày (Core\Support\Validity); truyền `maxes` để đổi (vd. REMIND_MAX).
 */
const model = defineModel({ type: Number, default: null });
const unit = defineModel('unit', { type: String, default: 'month' });

defineProps({
    inputId: { type: String, required: true },
    maxes: { type: Object, default: () => VALIDITY_MAX }, // { month, day }
    placeholder: { type: String, default: '' },
    invalid: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
});

const UNITS = [
    { value: 'month', label: 'Tháng', aria: 'Tính theo tháng' },
    { value: 'day', label: 'Ngày', aria: 'Tính theo ngày' },
];
const setValue = (v) => (model.value = v === undefined || v === '' ? null : v);
</script>

<template>
    <InputGroup class="dur">
        <InputNumber
            :modelValue="model"
            :inputId="inputId"
            :min="1"
            :max="maxes[unit]"
            :useGrouping="false"
            :placeholder="placeholder"
            fluid
            :invalid="invalid"
            :aria-required="required || undefined"
            @input="(e) => setValue(e.value)"
            @update:modelValue="setValue"
        />
        <Button
            v-for="u in UNITS"
            :key="u.value"
            type="button"
            :label="u.label"
            :aria-label="u.aria"
            :aria-pressed="unit === u.value"
            :severity="unit === u.value ? 'primary' : 'secondary'"
            :outlined="unit !== u.value"
            @click="unit = u.value"
        />
    </InputGroup>
</template>

<style>
.dur.p-inputgroup { flex-wrap: nowrap; }
.dur.p-inputgroup .p-inputnumber { flex: 1 1 auto; min-width: 3.5rem; }
.dur.p-inputgroup .p-button { flex: 0 0 auto; padding-inline: 0.7rem; }
</style>
