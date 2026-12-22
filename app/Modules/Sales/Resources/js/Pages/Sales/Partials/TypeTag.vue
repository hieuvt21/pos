<script setup>
import { typeLabel } from './types';

// Nhãn loại mặt hàng: Sản phẩm | Dịch vụ | Combo | Liệu trình. `tag` lấy từ server (SaleSearch::tag).
defineProps({ tag: { type: String, required: true } });
</script>

<template>
    <span class="sd-type" :class="`is-${tag}`">{{ typeLabel(tag) }}</span>
</template>
