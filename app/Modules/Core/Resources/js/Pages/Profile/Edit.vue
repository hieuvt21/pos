<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import NotifyPrefsForm from './Partials/NotifyPrefsForm.vue';

defineProps({
    profile: { type: Object, required: true },
    avatarPresets: { type: Array, default: () => [] },
    notify: { type: Object, required: true },
});
</script>

<template>
    <Head title="Hồ sơ cá nhân" />

    <AppLayout title="Hồ sơ cá nhân">
        <div class="pf-grid">
            <section class="app-panel">
                <div class="app-toolbar">
                    <p class="app-toolbar-note"><strong>Thông tin cá nhân</strong></p>
                </div>
                <UpdateProfileInformationForm :profile="profile" :avatar-presets="avatarPresets" class="ap-body" />
            </section>

            <section class="app-panel">
                <div class="app-toolbar">
                    <p class="app-toolbar-note"><strong>Đổi mật khẩu</strong></p>
                </div>
                <UpdatePasswordForm class="ap-body" />
            </section>

            <section id="thong-bao" class="app-panel pf-notify">
                <div class="app-toolbar">
                    <p class="app-toolbar-note"><strong>Thông báo</strong> · chọn nhận qua App, Telegram hoặc email riêng</p>
                </div>
                <NotifyPrefsForm :notify="notify" class="ap-body" />
            </section>
        </div>
    </AppLayout>
</template>

<style>
.pf-notify { grid-column: 1 / -1; }
</style>
