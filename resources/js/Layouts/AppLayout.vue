<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import ConfirmDialog from 'primevue/confirmdialog';
import Drawer from 'primevue/drawer';
import Menu from 'primevue/menu';
import Toast from 'primevue/toast';
import InstallAppBanner from '@/Components/InstallAppBanner.vue';
import InstallAppHelp from '@/Components/InstallAppHelp.vue';
import NotificationBell from '@/Components/NotificationBell.vue';
import SidebarNav from '@/Components/SidebarNav.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { useBranding } from '@/composables/useBranding';
import { routeMatches, useAppMode } from '@/composables/useInstallApp';
import { usePermission } from '@/composables/usePermission';
import { useUiSettings } from '@/composables/useUiSettings';
import { roleLabel } from '@/utils/labels';

defineProps({ title: { type: String, default: '' } });

const page = usePage();
const toast = useToast();
const { user, roles } = usePermission();
const { settings } = useUiSettings();
useBranding(); // áp dụng màu chủ đề của cửa hàng

const drawerOpen = ref(false);
const userMenu = ref();

const roleText = computed(() => roles.value.map(roleLabel).join(', '));
// Mở từ biểu tượng app riêng (vd. app Chấm công): chỉ còn trang của app đó
const { scope, inScope } = useAppMode();
// Trang ngoài app riêng vẫn mở được trong app riêng: hồ sơ, đổi mật khẩu
const APP_ALWAYS = ['profile.*', 'password.*'];

// Nút tắt trên thanh trên (POS, Gói của khách, Lịch hẹn...): server lọc theo quyền, khai báo ở module.php
const shortcuts = computed(() => (page.props.shortcuts ?? []).filter((s) => !scope.value || inScope(s.route)));

// Lỡ mở trang khác trong app riêng (vd. bấm thông báo đơn hàng) thì quay về trang của app;
// trong lúc chờ thì ẩn nội dung trang đó để không bị hiện thoáng qua
const leaving = ref(false);
watch(
    () => [page.url, scope.value?.key],
    () => {
        const s = scope.value;
        const name = route().current();
        leaving.value = !!s && !!name && !inScope(name) && !APP_ALWAYS.some((p) => routeMatches(name, p));
        if (leaving.value) router.visit(s.home, { replace: true });
    },
    { immediate: true, flush: 'post' },
);
const isCurrent = (s) => route().current(s.match ?? s.route);
const badgeText = (n) => (n > 99 ? '99+' : String(n));

const userItems = computed(() => [
    { label: 'Hồ sơ cá nhân', icon: 'pi pi-user', command: () => router.visit(route('profile.edit')) },
    { separator: true },
    { label: 'Đăng xuất', icon: 'pi pi-sign-out', command: () => router.post(route('logout')) },
]);

// Hiện thông báo flash từ server (with('success') / with('error'))
watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) toast.add({ severity: 'success', summary: flash.success, life: 3000 });
        if (flash?.error) toast.add({ severity: 'error', summary: flash.error, life: 5000 });
    },
    { immediate: true },
);
</script>

<template>
    <div class="app-shell" :data-sidebar="settings.sidebarMode">
        <div class="app-rail">
            <aside class="app-aside glass">
                <SidebarNav pinnable />
            </aside>
        </div>

        <div class="app-main">
            <header class="app-top glass">
                <Button
                    class="app-burger"
                    icon="pi pi-bars"
                    text
                    rounded
                    severity="secondary"
                    aria-label="Mở menu"
                    @click="drawerOpen = true"
                />
                <h1 class="app-title">{{ title }}</h1>

                <nav v-if="shortcuts.length" class="app-shortcuts" aria-label="Lối tắt">
                    <Link
                        v-for="s in shortcuts"
                        :key="s.route"
                        :href="route(s.route)"
                        class="app-sc"
                        :class="{ 'app-sc-dark': s.dark, 'is-active': isCurrent(s) }"
                        :aria-current="isCurrent(s) ? 'page' : undefined"
                        :aria-label="s.badge ? `${s.label}, ${s.badge} ${s.badge_label ?? ''}`.trim() : s.label"
                        :title="s.badge ? `${s.label} (${s.badge} ${s.badge_label ?? ''})`.trim() : s.label"
                    >
                        <i :class="s.icon" aria-hidden="true" />
                        <span class="app-sc-label">{{ s.label }}</span>
                        <span v-if="s.badge" class="app-sc-badge" aria-hidden="true">{{ badgeText(s.badge) }}</span>
                    </Link>
                </nav>

                <NotificationBell v-if="user?.id" :userId="user.id" />

                <button type="button" class="app-userbtn" aria-haspopup="true" @click="(e) => userMenu.toggle(e)">
                    <UserAvatar :name="user?.name" :url="user?.avatar_url" />
                    <span class="app-userinfo">
                        <strong>{{ user?.name }}</strong>
                        <small>{{ roleText }}</small>
                    </span>
                    <i class="pi pi-chevron-down app-chev" aria-hidden="true" />
                </button>
                <Menu ref="userMenu" :model="userItems" popup />
            </header>

            <main class="app-content">
                <!-- Đến từ Hệ thống → Cài đặt app (?cai-app=1): mời cài app của trang này -->
                <InstallAppBanner />
                <slot v-if="!leaving" />
            </main>
        </div>

        <!-- Menu cho điện thoại -->
        <Drawer
            v-model:visible="drawerOpen"
            position="left"
            :pt="{ root: { style: 'width:16rem' }, header: { style: 'display:none' }, content: { style: 'padding:0' } }"
        >
            <SidebarNav @navigate="drawerOpen = false" />
        </Drawer>

        <Toast position="top-right" />
        <ConfirmDialog />
        <InstallAppHelp />
    </div>
</template>
