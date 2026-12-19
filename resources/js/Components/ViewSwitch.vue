<script setup>
import SelectButton from 'primevue/selectbutton';

/** Nút chọn xem Danh sách hoặc Thẻ ở trang danh sách (đi cùng composables/useListView). */
const model = defineModel({ type: String, required: true });

const OPTIONS = [
    { value: 'table', icon: 'pi pi-list', label: 'Xem dạng danh sách' },
    { value: 'card', icon: 'pi pi-th-large', label: 'Xem dạng thẻ' },
];
</script>

<template>
    <SelectButton v-model="model" class="app-view-switch" :options="OPTIONS" optionValue="value" :allowEmpty="false" aria-label="Kiểu hiển thị">
        <template #option="{ option }">
            <i :class="option.icon" aria-hidden="true" :title="option.label" />
            <span class="sr-only">{{ option.label }}</span>
        </template>
    </SelectButton>
</template>
