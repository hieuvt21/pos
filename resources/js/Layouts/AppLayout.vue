<script setup>
import { watchEffect } from 'vue';
import { shellTitle } from '@/composables/useShellTitle';

/**
 * Bọc nội dung từng trang: <AppLayout title="Khách hàng">...</AppLayout>.
 * Khung thật (menu, thanh trên, chuông, toast) ở AppShell.vue, do app.js gắn một lần và GIỮ NGUYÊN khi đổi trang
 * (menu không bị cuộn về đầu, không phải dựng lại). Ở đây chỉ báo tên trang cho thanh trên.
 */
const props = defineProps({ title: { type: String, default: '' } });

watchEffect(() => (shellTitle.value = props.title));
</script>

<template>
    <slot />
</template>
