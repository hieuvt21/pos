<script setup>
import { computed } from 'vue';
import DatePicker from 'primevue/datepicker';
import { parseYmd, toYmd } from '@/utils/date';

/**
 * Ô chọn một ngày (lịch tiếng Việt, hiện dd/mm/yyyy), thay cho <input type="date"> của trình duyệt.
 * v-model là chuỗi 'YYYY-MM-DD' (hoặc null) giống server gửi/nhận.
 *   <DateInput v-model="form.doc_date" inputId="d-date" :max="today" :invalid="!!form.errors.doc_date" />
 */
const model = defineModel({ type: String, default: null });

const props = defineProps({
    inputId: { type: String, default: undefined },
    min: { type: String, default: null }, // 'YYYY-MM-DD'
    max: { type: String, default: null }, // 'YYYY-MM-DD'
    invalid: { type: Boolean, default: false },
    showClear: { type: Boolean, default: false },
    ariaLabel: { type: String, default: undefined },
    placeholder: { type: String, default: 'dd/mm/yyyy' },
    fluid: { type: Boolean, default: true },
});

const asDate = computed({
    get: () => parseYmd(model.value),
    set: (d) => (model.value = d instanceof Date ? toYmd(d) : null),
});
</script>

<template>
    <DatePicker
        v-model="asDate"
        :inputId="inputId"
        :minDate="parseYmd(props.min) ?? undefined"
        :maxDate="parseYmd(props.max) ?? undefined"
        :invalid="invalid"
        :showButtonBar="showClear"
        :ariaLabel="ariaLabel"
        :placeholder="placeholder"
        dateFormat="dd/mm/yy"
        showIcon
        iconDisplay="input"
        :fluid="fluid"
    />
</template>
