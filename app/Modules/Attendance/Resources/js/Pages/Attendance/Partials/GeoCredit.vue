<script setup>
/** Ghi nguồn địa chỉ: điều kiện dùng miễn phí OpenStreetMap. Chỉ hiện khi Cài đặt chọn nguồn OpenStreetMap. */
defineProps({
    source: { type: String, default: null },
});
</script>

<template>
    <p v-if="source" class="cc-credit">
        Địa chỉ ngoài cửa hàng: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">{{ source }}</a>
    </p>
</template>
