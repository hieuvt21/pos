<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';

/**
 * Ô sửa giá của một mặt hàng trong giỏ. Tách riêng để ô không bị vẽ lại khi tổng tiền đang tính (gõ nhanh không mất số).
 * `typing`: số đang gõ, `change`: chốt giá khi rời ô hoặc nhấn Enter (null = về giá gốc), `done`: đóng ô.
 */
const props = defineProps({
    id: { type: String, required: true },
    price: { type: Number, required: true }, // giá đang bán lúc mở ô
    base: { type: Number, required: true }, // giá gốc
    edited: { type: Boolean, default: false },
    decimals: { type: Number, default: 0 },
});
const emit = defineEmits(['typing', 'change', 'done']);

const value = ref(props.price);
const round = ref(0); // đổi để vẽ lại ô khi về giá gốc

const focus = () => document.getElementById(props.id)?.focus();
onMounted(focus);
// Bấm vào ô: bôi đen cả số để gõ giá mới ngay
const selectAll = (e) => setTimeout(() => e.target?.select?.(), 0);
const onTyping = (e) => emit('typing', e.value);
const onDone = () => emit('done');
function onCommit(v) {
    value.value = v ?? props.base;
    emit('change', v);
}
function reset() {
    value.value = props.base;
    round.value++;
    emit('change', null);
}
</script>

<template>
    <div class="pos-disc">
        <label :for="id">Giá bán</label>
        <InputNumber
            :key="round"
            :modelValue="value"
            :inputId="id"
            :min="0"
            :max="9999999999"
            :maxFractionDigits="decimals"
            locale="vi-VN"
            @focus="selectAll"
            @input="onTyping"
            @update:modelValue="onCommit"
            @keydown.enter="onDone"
        />
        <Button v-if="edited" label="Về giá gốc" icon="pi pi-undo" size="small" text @click="reset" />
    </div>
</template>
