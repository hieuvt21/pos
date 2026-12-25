<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BackupPanel from './Partials/BackupPanel.vue';
import DemoPanel from './Partials/DemoPanel.vue';
import UploadPanel from './Partials/UploadPanel.vue';
import WipePanel from './Partials/WipePanel.vue';

/*
 * Hệ thống → Dữ liệu (chỉ quản trị viên, quyết định #126): Sao lưu, Ảnh công việc, Dữ liệu mẫu, Xóa dữ liệu.
 * Mọi thao tác ở đây hỏi mật khẩu của người bấm (quyết định #124). Props lấy từ DataController::props.
 */
defineProps({
    data: { type: Object, required: true },
});
</script>

<template>
    <Head title="Dữ liệu" />

    <AppLayout title="Dữ liệu">
        <BackupPanel :backups="data.backups" :keep="data.keep" :drive="data.drive" :stores="data.stores" />
        <UploadPanel v-for="s in data.stores" :key="s.key" :store="s" />
        <DemoPanel :demo="data.demo" :sets="data.sets" :word="data.confirm.some" />
        <WipePanel :sets="data.sets" :history="data.history" :words="data.confirm" />
    </AppLayout>
</template>
