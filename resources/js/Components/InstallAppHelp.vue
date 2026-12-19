<script setup>
import Button from 'primevue/button';
import AppDialog from '@/Components/AppDialog.vue';
import { useInstallApp } from '@/composables/useInstallApp';

// Hướng dẫn cài app khi trình duyệt không có lời mời cài (iPhone, đã từ chối, chưa đủ điều kiện...)
const { app, helpOpen, platform } = useInstallApp();
</script>

<template>
    <AppDialog v-model:visible="helpOpen" :header="`Cài app ${app?.name ?? ''}`" :style="{ width: '26rem' }">
        <div class="app-install">
            <div v-if="app" class="app-install-app">
                <img v-if="app.icon" :src="app.icon" alt="" width="56" height="56" />
                <div>
                    <strong>{{ app.name }}</strong>
                    <span>Mở từ màn hình chính như một ứng dụng.</span>
                </div>
            </div>

            <p v-if="platform === 'insecure'" class="app-install-warn">
                <i class="pi pi-lock" aria-hidden="true" />
                Trang đang mở bằng <b>http</b>. Cần mở bằng <b>https</b> thì mới cài được app.
            </p>

            <ol v-else-if="platform === 'ios'" class="app-install-steps">
                <li>Mở trang này bằng <b>Safari</b>.</li>
                <li>Bấm nút <b>Chia sẻ</b> <i class="pi pi-upload" aria-hidden="true" /> ở thanh dưới.</li>
                <li>Chọn <b>Thêm vào MH chính</b>, rồi bấm <b>Thêm</b>.</li>
            </ol>

            <ol v-else-if="platform === 'android'" class="app-install-steps">
                <li>Bấm menu <b>⋮</b> ở góc trên của Chrome.</li>
                <li>Chọn <b>Cài đặt ứng dụng</b> (hoặc <b>Thêm vào màn hình chính</b>).</li>
                <li>Bấm <b>Cài đặt</b>.</li>
            </ol>

            <ol v-else class="app-install-steps">
                <li>Bấm biểu tượng cài đặt <i class="pi pi-desktop" aria-hidden="true" /> ở cuối thanh địa chỉ.</li>
                <li>Hoặc mở menu <b>⋮</b> → <b>Truyền, lưu và chia sẻ</b> → <b>Cài đặt trang dưới dạng ứng dụng</b>.</li>
            </ol>

            <p class="app-install-note">
                <template v-if="platform === 'android' && app && app.key !== 'main'">
                    Chrome báo “đã cài” dù chưa có app {{ app.name }}: gỡ app chính ra, cài {{ app.name }} trước rồi cài lại app chính.
                </template>
                Đã cài rồi thì mở app từ màn hình chính. Muốn cài app khác (vd. app chính / app Chấm công), vào Hệ thống → Cài đặt
                app.
            </p>
        </div>

        <template #footer>
            <div class="dialog-actions">
                <Button label="Đã hiểu" @click="helpOpen = false" />
            </div>
        </template>
    </AppDialog>
</template>

<style>
.app-install { display: grid; gap: 0.9rem; }
.app-install-app { display: flex; align-items: center; gap: 0.75rem; }
.app-install-app img { flex: none; width: 3.5rem; height: 3.5rem; border-radius: 0.9rem; box-shadow: 0 4px 12px rgba(28, 58, 68, 0.18); }
.app-install-app div { display: grid; gap: 0.1rem; min-width: 0; }
.app-install-app span { color: var(--app-muted); font-size: 0.88rem; }
.app-install-steps { margin: 0; padding-left: 1.25rem; display: grid; gap: 0.45rem; line-height: 1.45; }
.app-install-steps .pi { font-size: 0.85rem; color: var(--app-primary); }
.app-install-warn { margin: 0; padding: 0.65rem 0.8rem; border-radius: 0.7rem; background: #fef3c7; color: #92400e; line-height: 1.45; }
.app-install-note { margin: 0; color: var(--app-muted); font-size: 0.85rem; line-height: 1.45; }
</style>
