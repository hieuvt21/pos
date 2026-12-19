<script setup>
import { reactive } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InstallAppSettings from '@/Components/InstallAppSettings.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useInstallApp } from '@/composables/useInstallApp';
import BackupPanel from './Partials/BackupPanel.vue';
import CachePanel from './Partials/CachePanel.vue';
import WipePanel from './Partials/WipePanel.vue';

/*
 * Hệ thống → Cài đặt app: cài app chính và các app riêng (vd. Chấm công) lên màn hình chính.
 * Trình duyệt chỉ mời cài app của trang đang mở: app chính cài ngay tại đây,
 * app riêng thì mở trang của app đó (?cai-app=1) rồi bấm Cài app ở ô mời phía trên trang.
 * Nút "Đổi tên, ảnh" có ở mọi app người dùng được quản lý (`settings` khác null), kể cả app chính.
 * Phần Bộ nhớ đệm: ai cũng xóa được cache của máy mình; bật / tắt và xóa mọi máy cần quyền cài đặt (`canBrand`).
 * Quản trị viên có thêm phần Sao lưu và Xóa dữ liệu ở cuối trang (`data`, người khác nhận null).
 */
defineProps({
    apps: { type: Array, required: true },
    badgeIcons: { type: Array, default: () => [] },
    canBrand: { type: Boolean, default: false },
    data: { type: Object, default: null },
});

const { standalone, install, platform } = useInstallApp();
const editing = reactive({});

function installApp(a) {
    if (a.url) window.location.assign(a.url); // tải hẳn trang để trình duyệt đọc manifest của app đó
    else install();
}
</script>

<template>
    <Head title="Cài đặt app" />

    <AppLayout title="Cài đặt app">
        <section class="app-panel">
            <div class="app-toolbar">
                <p class="app-toolbar-note">Cài app lên màn hình chính của điện thoại, máy tính bảng hoặc máy tính để mở nhanh như một ứng dụng.</p>
            </div>

            <div class="ap-body ia-list">
                <p v-if="standalone" class="ap-note ia-standalone">
                    <i class="pi pi-check-circle" aria-hidden="true" />
                    Bạn đang mở trong app. Muốn cài thêm app khác, mở trang này bằng trình duyệt (Chrome, Safari…).
                </p>

                <article v-for="a in apps" :key="a.key" class="ia-card">
                    <div class="ia-head">
                        <img v-if="a.icon" :src="a.icon" alt="" class="ia-icon" width="56" height="56" />
                        <span v-else class="ia-icon ia-icon-default" aria-hidden="true"><i :class="['pi', a.glyph]" /></span>

                        <div class="ia-text">
                            <strong>{{ a.name }}</strong>
                            <span v-if="a.note">{{ a.note }}</span>
                        </div>

                        <div class="ia-actions">
                            <Button
                                v-if="a.settings"
                                :label="editing[a.key] ? 'Đóng' : 'Đổi tên, ảnh'"
                                :icon="editing[a.key] ? 'pi pi-times' : 'pi pi-pencil'"
                                size="small"
                                text
                                severity="secondary"
                                :aria-expanded="!!editing[a.key]"
                                @click="editing[a.key] = !editing[a.key]"
                            />
                            <Button
                                label="Cài app"
                                :aria-label="`Cài app ${a.name}`"
                                icon="pi pi-download"
                                size="small"
                                :disabled="standalone"
                                @click="installApp(a)"
                            />
                        </div>
                    </div>

                    <div v-if="a.settings && editing[a.key]" class="ia-edit">
                        <InstallAppSettings :app="a.settings" :badgeGroups="badgeIcons" />
                    </div>
                </article>

                <p v-if="platform === 'android' && apps.length > 1" class="ap-note ia-order">
                    <i class="pi pi-info-circle" aria-hidden="true" />
                    <span>
                        Muốn có cả hai app trên máy này: cài <b>{{ apps[1].name }}</b> trước, rồi mới cài <b>{{ apps[0].name }}</b>.
                        Đã cài {{ apps[0].name }} rồi mà không cài được {{ apps[1].name }} thì gỡ cả hai ra và cài lại theo thứ tự này.
                    </span>
                </p>
                <p v-if="canBrand" class="ia-hint">
                    Ở đây chỉ đổi tên và biểu tượng trên màn hình chính. Tên, logo hiện bên trong app đổi ở
                    <Link :href="route('appearance.edit')">Giao diện</Link>.
                </p>
                <p class="ia-hint">
                    Trên iPhone dùng Safari: bấm Cài app sẽ hiện hướng dẫn. Đã cài rồi thì mở app từ màn hình chính.
                </p>
            </div>
        </section>

        <CachePanel :canManage="canBrand" />

        <template v-if="data">
            <BackupPanel :backups="data.backups" :keep="data.keep" :drive="data.drive" />
            <WipePanel :sets="data.sets" :history="data.history" :words="data.confirm" />
        </template>
    </AppLayout>
</template>

<style>
.ia-list { display: grid; gap: 0.9rem; }
.ia-standalone, .ia-order { display: flex; align-items: center; gap: 0.5rem; margin: 0; }
.ia-order { align-items: flex-start; line-height: 1.45; }
.ia-order .pi { margin-top: 0.2rem; color: var(--app-primary); }
.ia-standalone .pi { color: var(--app-primary); }
.ia-card { padding: 0.9rem 1rem; border-radius: 1rem; background: rgba(255, 255, 255, 0.6); border: 1px solid var(--app-line); }
.ia-head { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 0.6rem 0.9rem; }
.ia-icon { width: 3.5rem; height: 3.5rem; border-radius: 0.9rem; object-fit: cover; box-shadow: 0 4px 12px rgba(28, 58, 68, 0.18); }
.ia-icon-default { display: grid; place-items: center; background: linear-gradient(135deg, var(--p-primary-500), var(--p-primary-700)); color: #fff; }
.ia-icon-default .pi { font-size: 1.5rem; }
.ia-text { display: grid; gap: 0.15rem; min-width: 0; }
.ia-text strong { font-size: 1.02rem; }
.ia-text span { color: var(--app-muted); font-size: 0.86rem; line-height: 1.4; }
.ia-actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.4rem; }
.ia-edit { margin-top: 0.9rem; padding-top: 0.9rem; border-top: 1px solid var(--app-line); }
.ia-hint { margin: 0; color: var(--app-muted); font-size: 0.86rem; }
.ia-hint a { color: var(--app-primary); font-weight: 600; }
@media (min-width: 640px) {
    .ia-head { grid-template-columns: auto minmax(0, 1fr) auto; }
    .ia-actions { grid-column: auto; }
}
</style>
