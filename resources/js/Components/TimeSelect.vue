<script setup>
import { computed } from 'vue';
import Select from 'primevue/select';

/**
 * Chọn giờ dạng 24 giờ 'HH:MM' (v-model, '' = chưa chọn), danh sách mỗi `step` phút từ `start` đến `end` giờ.
 * Gõ để lọc nhanh: "9:30", "0930" hay "930" đều ra 09:30. Không dùng <input type="time"> vì hiện AM/PM theo máy và khó gõ trên máy tính bảng.
 *   <TimeSelect v-model="form.time" inputId="lh-time" />
 */
const model = defineModel({ type: String, default: '' });

const props = defineProps({
    inputId: { type: String, default: undefined },
    start: { type: Number, default: 6 },
    end: { type: Number, default: 22 },
    step: { type: Number, default: 15 },
    placeholder: { type: String, default: 'Chưa hẹn giờ' },
    invalid: { type: Boolean, default: false },
});

// Máy có chuột/bàn phím: mở danh sách là gõ lọc ngay; màn cảm ứng thì không, để bàn phím ảo không che danh sách
const finePointer = typeof window !== 'undefined' && window.matchMedia?.('(pointer: fine)').matches;

const two = (n) => String(n).padStart(2, '0');
const option = (v) => {
    const [h, m] = v.split(':');
    return { value: v, label: v, keys: `${v} ${h}${m} ${Number(h)}:${m} ${Number(h)}${m}` };
};

const options = computed(() => {
    const list = [];
    for (let t = props.start * 60; t <= props.end * 60; t += props.step) list.push(`${two(Math.floor(t / 60))}:${two(t % 60)}`);
    // Giờ đã lưu không nằm trong danh sách (vd 09:40) thì vẫn hiện để không mất
    if (model.value && /^\d{2}:\d{2}$/.test(model.value) && !list.includes(model.value)) list.push(model.value);
    return list.sort().map(option);
});
</script>

<template>
    <Select
        :modelValue="model || null"
        :inputId="inputId"
        :options="options"
        optionLabel="label"
        optionValue="value"
        :filterFields="['keys']"
        filter
        :autoFilterFocus="finePointer"
        filterPlaceholder="Gõ giờ, ví dụ 9:30"
        :placeholder="placeholder"
        showClear
        scrollHeight="16rem"
        :invalid="invalid"
        fluid
        @update:modelValue="(v) => (model = v ?? '')"
    />
</template>
